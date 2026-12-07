<?php
/**
 * @file classes/services/PriorityTokenService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityTokenService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Token generation, SHA-256 hashing, link expiration, and correspondent email verification.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

class PriorityTokenService
{
    /** @var string */
    protected $secretKey;

    /**
     * Constructor.
     * @param string|null $secretKey Optional override for testing; defaults to OJS config security salt.
     */
    public function __construct($secretKey = null)
    {
        if ($secretKey !== null && $secretKey !== '') {
            $this->secretKey = (string) $secretKey;
        } elseif (class_exists('Config')) {
            $salt = Config::getVar('security', 'salt');
            $dbName = Config::getVar('database', 'name');
            $this->secretKey = ($salt ?: 'ojs-priority-default-key') . ':' . ($dbName ?: 'ojs33');
        } else {
            $this->secretKey = 'ojs-priority-fallback-secret';
        }
    }

    /**
     * Generate a new cryptographic seed, derive a >=32-character random URL token,
     * and compute its SHA-256 hash for database storage.
     *
     * @param int $submissionId
     * @return array{seed: string, plainToken: string, tokenHash: string}
     */
    public function generateTokenBundle($submissionId)
    {
        $seed = bin2hex(random_bytes(24)); // 48 hex chars of CSPRNG entropy
        $plainToken = $this->derivePlainToken((int) $submissionId, $seed);
        $tokenHash = $this->hashToken($plainToken);

        return [
            'seed' => $seed,
            'plainToken' => $plainToken,
            'tokenHash' => $tokenHash,
        ];
    }

    /**
     * Deterministically re-derive the 36-character URL token from the server secret and article's stored seed,
     * allowing JM/CS to copy or resend the link & QR anytime while keeping only SHA-256 token_hash in DB.
     *
     * @param int $submissionId
     * @param string $seed
     * @return string 36-character URL-safe lowercase alphanumeric token (>= 32 chars)
     */
    public function derivePlainToken($submissionId, $seed)
    {
        $rawBytes = hash_hmac('sha256', 'priority-token:v1:' . (int) $submissionId . ':' . $seed, $this->secretKey, true);
        // Base32-like URL-safe alphabet (36 chars -> ~180 bits representation from 256-bit HMAC)
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $alphabetLen = strlen($alphabet);
        $token = '';
        $bytes = array_values(unpack('C*', $rawBytes));
        for ($i = 0; $i < 36; $i++) {
            $b1 = $bytes[$i % count($bytes)];
            $b2 = $bytes[($i * 7 + 3) % count($bytes)];
            $idx = (($b1 ^ ($b2 << 1)) + $i) & 0x1f;
            $token .= $alphabet[$idx % $alphabetLen];
        }
        return $token;
    }

    /**
     * Hash a plain token with SHA-256 for storage and database lookup.
     *
     * @param string $plainToken
     * @return string 64-char hex SHA-256 digest
     */
    public function hashToken($plainToken)
    {
        return hash('sha256', trim((string) $plainToken));
    }

    /**
     * Determine whether a PriorityArticle link is currently valid or expired/deactivated.
     * Links automatically expire 3 months after the article is published or declined.
     *
     * @param PriorityArticle $article
     * @param int $expiryMonths Default 3 months
     * @param string|null $now Optional reference datetime
     * @return array{isValid: bool, reason: string|null, expiresAt: string|null}
     */
    public function evaluateLinkValidity($article, $expiryMonths = PriorityConstants::DEFAULT_LINK_EXPIRY_MONTHS, $now = null)
    {
        if (!$article) {
            return ['isValid' => false, 'reason' => 'not_found', 'expiresAt' => null];
        }

        if (!$article->getIsActive()) {
            return ['isValid' => false, 'reason' => 'deactivated', 'expiresAt' => null];
        }

        $expiresAt = null;
        $completedAt = $article->getCompletedAt();
        if (!empty($completedAt)) {
            $completedTs = strtotime($completedAt);
            $expiresTs = strtotime('+' . max(1, (int) $expiryMonths) . ' months', $completedTs);
            $expiresAt = date('Y-m-d H:i:s', $expiresTs);
            $refTs = $now ? strtotime($now) : time();

            if ($refTs > $expiresTs) {
                return [
                    'isValid' => false,
                    'reason' => 'expired',
                    'expiresAt' => $expiresAt,
                ];
            }
        }

        return [
            'isValid' => true,
            'reason' => null,
            'expiresAt' => $expiresAt,
        ];
    }

    /**
     * Verify candidate email strictly against the current correspondent (primary contact) email in OJS.
     * Co-author emails and empty values are strictly rejected. Uses constant-time comparison.
     *
     * @param string $inputEmail
     * @param string|null $correspondentEmail
     * @return bool
     */
    public function verifyCorrespondentEmail($inputEmail, $correspondentEmail)
    {
        $normalizedInput = strtolower(trim((string) $inputEmail));
        $normalizedActual = strtolower(trim((string) $correspondentEmail));

        if ($normalizedInput === '' || $normalizedActual === '' || !filter_var($normalizedInput, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        return hash_equals(hash('sha256', $normalizedActual), hash('sha256', $normalizedInput));
    }
}
