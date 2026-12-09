<?php

/**
 * @file plugins/generic/priorityDashboard/classes/qr/PriorityQrCodeGenerator.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityQrCodeGenerator
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Self-contained ISO/IEC 18004 QR Code encoder producing SVG and PNG outputs without external dependencies.
 * Supports Byte mode for QR Versions 1 through 10 (EC Level M/L, up to 271 UTF-8 bytes),
 * GF(256) Reed-Solomon error correction, and penalty-minimized mask selection.
 */

class PriorityQrCodeGenerator {

	/**
	 * Version capacity table for Byte Mode:
	 * [version => [ecLevelIndicatorBits, totalCodewords, ecCodewordsPerBlock, numBlocksGroup1, dataCodewordsGroup1, numBlocksGroup2, dataCodewordsGroup2, maxBytes]]
	 * EC Level M (indicator 00 = 0) for Versions 1..8, EC Level L (indicator 01 = 1) for Versions 9..10 for long URLs.
	 * @var array<int, array>
	 */
	protected static $versionSpecs = [
		1 => [0, 26, 10, 1, 16, 0, 0, 14],
		2 => [0, 44, 16, 1, 28, 0, 0, 26],
		3 => [0, 70, 26, 1, 44, 0, 0, 42],
		4 => [0, 100, 18, 2, 32, 0, 0, 62],
		5 => [0, 134, 24, 2, 43, 0, 0, 84],
		6 => [0, 172, 16, 4, 27, 0, 0, 106],
		7 => [0, 196, 18, 4, 31, 0, 0, 122],
		8 => [0, 242, 22, 2, 38, 2, 39, 152],
		9 => [1, 292, 30, 2, 116, 0, 0, 230],
		10 => [1, 346, 18, 2, 68, 2, 69, 271],
	];

	/**
	 * Alignment pattern center positions per QR version.
	 * @var array<int, int[]>
	 */
	protected static $alignmentPositions = [
		1 => [],
		2 => [6, 18],
		3 => [6, 22],
		4 => [6, 26],
		5 => [6, 30],
		6 => [6, 34],
		7 => [6, 22, 38],
		8 => [6, 24, 42],
		9 => [6, 26, 46],
		10 => [6, 28, 50],
	];

	/**
	 * Render a QR code as a crisp, scalable SVG document.
	 *
	 * @param string $payload URL or text to encode
	 * @param int $moduleSize Pixel width of each module
	 * @param int $margin Quiet zone width in modules (minimum 4 recommended)
	 * @return string SVG XML string
	 */
	public function generateSvg($payload, $moduleSize = 6, $margin = 4) {
		$matrix = $this->encodeMatrix((string) $payload);
		$size = count($matrix);
		$moduleSize = max(2, (int) $moduleSize);
		$margin = max(2, (int) $margin);
		$totalModules = $size + ($margin * 2);
		$pixelDim = $totalModules * $moduleSize;

		$paths = [];
		for ($r = 0; $r < $size; $r++) {
			for ($c = 0; $c < $size; $c++) {
				if ($matrix[$r][$c] === 1) {
					$x = ($c + $margin) * $moduleSize;
					$y = ($r + $margin) * $moduleSize;
					$paths[] = 'M' . $x . ',' . $y . 'h' . $moduleSize . 'v' . $moduleSize . 'h-' . $moduleSize . 'z';
				}
			}
		}

		$d = implode('', $paths);
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="' . $pixelDim . '" height="' . $pixelDim . '" viewBox="0 0 ' . $pixelDim . ' ' . $pixelDim . '" shape-rendering="crispEdges">'
			. '<rect width="100%" height="100%" fill="#ffffff"/>'
			. '<path d="' . $d . '" fill="#0f172a"/>'
			. '</svg>';
	}

	/**
	 * Render a QR code as a binary PNG image string.
	 * Uses GD when available, with a pure-PHP zlib PNG chunk encoder fallback.
	 *
	 * @param string $payload URL or text to encode
	 * @param int $moduleSize Pixel width of each module
	 * @param int $margin Quiet zone width in modules
	 * @return string Binary PNG bytes
	 */
	public function generatePng($payload, $moduleSize = 8, $margin = 4) {
		$matrix = $this->encodeMatrix((string) $payload);
		$size = count($matrix);
		$moduleSize = max(2, (int) $moduleSize);
		$margin = max(2, (int) $margin);
		$totalModules = $size + ($margin * 2);
		$pixelDim = $totalModules * $moduleSize;

		if (function_exists('imagecreatetruecolor') && function_exists('imagepng')) {
			$img = imagecreatetruecolor($pixelDim, $pixelDim);
			$white = imagecolorallocate($img, 255, 255, 255);
			$dark = imagecolorallocate($img, 15, 23, 42);
			imagefilledrectangle($img, 0, 0, $pixelDim - 1, $pixelDim - 1, $white);

			for ($r = 0; $r < $size; $r++) {
				for ($c = 0; $c < $size; $c++) {
					if ($matrix[$r][$c] === 1) {
						$x1 = ($c + $margin) * $moduleSize;
						$y1 = ($r + $margin) * $moduleSize;
						imagefilledrectangle($img, $x1, $y1, $x1 + $moduleSize - 1, $y1 + $moduleSize - 1, $dark);
					}
				}
			}

			ob_start();
			imagepng($img);
			$pngData = ob_get_clean();
			if (PHP_VERSION_ID < 80000) {
				imagedestroy($img);
			}
			return $pngData;
		}

		return $this->encodeRawGrayscalePng($matrix, $pixelDim, $moduleSize, $margin);
	}

	/**
	 * Encode text payload into a 2D QR module matrix (0 = light, 1 = dark).
	 *
	 * @param string $payload
	 * @return array<int, array<int, int>>
	 */
	public function encodeMatrix($payload) {
		$bytes = array_values(unpack('C*', $payload));
		$byteCount = count($bytes);

		$selectedVersion = null;
		foreach (self::$versionSpecs as $ver => $spec) {
			if ($byteCount <= $spec[7]) {
				$selectedVersion = $ver;
				break;
			}
		}

		if ($selectedVersion === null) {
			$msg = function_exists('__')
				? __('plugins.generic.priorityDashboard.error.qrPayloadTooLong')
				: 'QR payload exceeds maximum supported length (271 bytes).';
			throw new InvalidArgumentException($msg);
		}

		$spec = self::$versionSpecs[$selectedVersion];
		list($ecIndicator, $totalCodewords, $ecPerBlock, $g1Blocks, $g1DataCw, $g2Blocks, $g2DataCw) = $spec;
		$totalDataCodewords = ($g1Blocks * $g1DataCw) + ($g2Blocks * $g2DataCw);

		// Build bit stream: Mode 0100 (Byte), length (8 bits for v1-9, 16 bits for v10+)
		$bits = [];
		$this->appendBits($bits, 0b0100, 4);
		$lenBits = $selectedVersion <= 9 ? 8 : 16;
		$this->appendBits($bits, $byteCount, $lenBits);
		foreach ($bytes as $b) {
			$this->appendBits($bits, $b, 8);
		}

		// Terminator (up to 4 zero bits)
		$capacityBits = $totalDataCodewords * 8;
		$terminator = min(4, $capacityBits - count($bits));
		$this->appendBits($bits, 0, $terminator);

		// Pad to byte boundary
		while ((count($bits) % 8) !== 0) {
			$bits[] = 0;
		}

		// Pad bytes alternating 0xEC, 0x11
		$padBytes = [0xEC, 0x11];
		$padIdx = 0;
		while (count($bits) < $capacityBits) {
			$this->appendBits($bits, $padBytes[$padIdx % 2], 8);
			$padIdx++;
		}

		// Pack bits into data codewords
		$dataCodewords = [];
		for ($i = 0; $i < $totalDataCodewords; $i++) {
			$val = 0;
			for ($b = 0; $b < 8; $b++) {
				$val = ($val << 1) | $bits[($i * 8) + $b];
			}
			$dataCodewords[] = $val;
		}

		// Split into blocks, compute Reed-Solomon EC codewords, and interleave
		$interleaved = $this->interleaveWithEcc($dataCodewords, $ecPerBlock, $g1Blocks, $g1DataCw, $g2Blocks, $g2DataCw);
		if (count($interleaved) !== $totalCodewords) {
			$msg = function_exists('__')
				? __('plugins.generic.priorityDashboard.error.qrEncodingFailed')
				: 'QR codeword interleaving length mismatch.';
			throw new RuntimeException($msg);
		}

		// Build base matrix with function patterns
		$dim = 17 + (4 * $selectedVersion);
		$matrix = array_fill(0, $dim, array_fill(0, $dim, 0));
		$isFunction = array_fill(0, $dim, array_fill(0, $dim, false));

		$this->drawFunctionPatterns($matrix, $isFunction, $selectedVersion, $ecIndicator);
		$this->placeCodewords($matrix, $isFunction, $interleaved);

		// Choose best mask (0..7) minimizing ISO penalty score
		$bestMask = 0;
		$bestPenalty = PHP_INT_MAX;
		$bestMatrix = null;

		for ($mask = 0; $mask < 8; $mask++) {
			$candidate = $matrix;
			$this->applyMask($candidate, $isFunction, $mask);
			$this->drawFormatBits($candidate, $ecIndicator, $mask);
			$penalty = $this->calculatePenalty($candidate);
			if ($penalty < $bestPenalty) {
				$bestPenalty = $penalty;
				$bestMask = $mask;
				$bestMatrix = $candidate;
			}
		}

		return $bestMatrix;
	}

	/**
	 * Append N big-endian bits of $value onto $bits.
	 *
	 * @param array &$bits
	 * @param int $value
	 * @param int $numBits
	 */
	protected function appendBits(&$bits, $value, $numBits) {
		for ($i = $numBits - 1; $i >= 0; $i--) {
			$bits[] = (($value >> $i) & 1);
		}
	}

	/**
	 * Compute Reed-Solomon error correction and interleave blocks.
	 *
	 * @param int[] $dataCodewords
	 * @param int $ecPerBlock
	 * @param int $g1Blocks
	 * @param int $g1DataCw
	 * @param int $g2Blocks
	 * @param int $g2DataCw
	 * @return int[]
	 */
	protected function interleaveWithEcc($dataCodewords, $ecPerBlock, $g1Blocks, $g1DataCw, $g2Blocks, $g2DataCw) {
		$generator = $this->buildReedSolomonGenerator($ecPerBlock);
		$dataBlocks = [];
		$ecBlocks = [];
		$offset = 0;

		for ($i = 0; $i < $g1Blocks; $i++) {
			$block = array_slice($dataCodewords, $offset, $g1DataCw);
			$offset += $g1DataCw;
			$dataBlocks[] = $block;
			$ecBlocks[] = $this->computeReedSolomonRemainder($block, $generator);
		}
		for ($i = 0; $i < $g2Blocks; $i++) {
			$block = array_slice($dataCodewords, $offset, $g2DataCw);
			$offset += $g2DataCw;
			$dataBlocks[] = $block;
			$ecBlocks[] = $this->computeReedSolomonRemainder($block, $generator);
		}

		$result = [];
		$maxDataLen = max($g1DataCw, $g2DataCw);
		for ($col = 0; $col < $maxDataLen; $col++) {
			foreach ($dataBlocks as $block) {
				if ($col < count($block)) {
					$result[] = $block[$col];
				}
			}
		}
		for ($col = 0; $col < $ecPerBlock; $col++) {
			foreach ($ecBlocks as $ecBlock) {
				$result[] = $ecBlock[$col];
			}
		}

		return $result;
	}

	/**
	 * Multiply two elements in GF(256) with primitive polynomial 0x11D.
	 *
	 * @param int $x
	 * @param int $y
	 * @return int
	 */
	protected function gfMultiply($x, $y) {
		$z = 0;
		for ($i = 7; $i >= 0; $i--) {
			$z = ($z << 1) ^ (($z >> 7) * 0x11D);
			$z ^= (($y >> $i) & 1) * $x;
		}
		return $z;
	}

	/**
	 * Build Reed-Solomon generator polynomial of given degree.
	 *
	 * @param int $degree
	 * @return int[]
	 */
	protected function buildReedSolomonGenerator($degree) {
		$poly = array_fill(0, $degree, 0);
		$poly[$degree - 1] = 1;
		$root = 1;
		for ($i = 0; $i < $degree; $i++) {
			for ($j = 0; $j < $degree; $j++) {
				$poly[$j] = $this->gfMultiply($poly[$j], $root);
				if ($j + 1 < $degree) {
					$poly[$j] ^= $poly[$j + 1];
				}
			}
			$root = $this->gfMultiply($root, 0x02);
		}
		return $poly;
	}

	/**
	 * Compute Reed-Solomon remainder codewords for a data block.
	 *
	 * @param int[] $data
	 * @param int[] $generator
	 * @return int[]
	 */
	protected function computeReedSolomonRemainder($data, $generator) {
		$degree = count($generator);
		$rem = array_fill(0, $degree, 0);
		foreach ($data as $byte) {
			$factor = $byte ^ array_shift($rem);
			$rem[] = 0;
			for ($i = 0; $i < $degree; $i++) {
				$rem[$i] ^= $this->gfMultiply($generator[$i], $factor);
			}
		}
		return $rem;
	}

	/**
	 * Draw finder patterns, timing patterns, alignment patterns, dark module, and format/version placeholders.
	 *
	 * @param array &$matrix
	 * @param array &$isFunction
	 * @param int $version
	 * @param int $ecIndicator
	 * @return void
	 */
	protected function drawFunctionPatterns(&$matrix, &$isFunction, $version, $ecIndicator) {
		$dim = count($matrix);

		// Timing patterns
		for ($i = 0; $i < $dim; $i++) {
			$bit = ($i % 2 === 0) ? 1 : 0;
			$this->setFunctionModule($matrix, $isFunction, 6, $i, $bit);
			$this->setFunctionModule($matrix, $isFunction, $i, 6, $bit);
		}

		// Three 7x7 finder patterns + separators
		$this->drawFinderPattern($matrix, $isFunction, 3, 3);
		$this->drawFinderPattern($matrix, $isFunction, $dim - 4, 3);
		$this->drawFinderPattern($matrix, $isFunction, 3, $dim - 4);

		// Alignment patterns
		$alignCoords = self::$alignmentPositions[$version];
		$numAlign = count($alignCoords);
		for ($i = 0; $i < $numAlign; $i++) {
			for ($j = 0; $j < $numAlign; $j++) {
				if (($i === 0 && $j === 0) || ($i === 0 && $j === $numAlign - 1) || ($i === $numAlign - 1 && $j === 0)) {
					continue;
				}
				$this->drawAlignmentPattern($matrix, $isFunction, $alignCoords[$i], $alignCoords[$j]);
			}
		}

		// Reserve format info modules & dark module
		for ($i = 0; $i <= 8; $i++) {
			if ($i !== 6) {
				$isFunction[8][$i] = true;
				$isFunction[$i][8] = true;
			}
		}
		for ($i = 0; $i < 8; $i++) {
			$isFunction[8][$dim - 1 - $i] = true;
			$isFunction[$dim - 1 - $i][8] = true;
		}
		// Always-dark module
		$this->setFunctionModule($matrix, $isFunction, $dim - 8, 8, 1);

		// Version info for versions >= 7
		if ($version >= 7) {
			$rem = $version;
			for ($i = 0; $i < 12; $i++) {
				$rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
			}
			$verBits = ($version << 12) | $rem;
			for ($i = 0; $i < 18; $i++) {
				$bit = ($verBits >> $i) & 1;
				$a = $dim - 11 + ($i % 3);
				$b = intdiv($i, 3);
				$this->setFunctionModule($matrix, $isFunction, $b, $a, $bit);
				$this->setFunctionModule($matrix, $isFunction, $a, $b, $bit);
			}
		}

		$this->drawFormatBits($matrix, $ecIndicator, 0);
	}

	/**
	 * Draw a 7x7 QR finder pattern and its separator centered at ($centerCol, $centerRow).
	 *
	 * @param array $matrix
	 * @param array $isFunction
	 * @param int $centerCol
	 * @param int $centerRow
	 * @return void
	 */
	protected function drawFinderPattern(&$matrix, &$isFunction, $centerCol, $centerRow) {
		$dim = count($matrix);
		for ($dy = -4; $dy <= 4; $dy++) {
			for ($dx = -4; $dx <= 4; $dx++) {
				$r = $centerRow + $dy;
				$c = $centerCol + $dx;
				if ($r >= 0 && $r < $dim && $c >= 0 && $c < $dim) {
					$dist = max(abs($dx), abs($dy));
					$bit = ($dist !== 2 && $dist !== 4) ? 1 : 0;
					$this->setFunctionModule($matrix, $isFunction, $r, $c, $bit);
				}
			}
		}
	}

	/**
	 * Draw a 5x5 QR alignment pattern centered at ($centerCol, $centerRow).
	 *
	 * @param array $matrix
	 * @param array $isFunction
	 * @param int $centerCol
	 * @param int $centerRow
	 * @return void
	 */
	protected function drawAlignmentPattern(&$matrix, &$isFunction, $centerCol, $centerRow) {
		for ($dy = -2; $dy <= 2; $dy++) {
			for ($dx = -2; $dx <= 2; $dx++) {
				$dist = max(abs($dx), abs($dy));
				$bit = ($dist !== 1) ? 1 : 0;
				$this->setFunctionModule($matrix, $isFunction, $centerRow + $dy, $centerCol + $dx, $bit);
			}
		}
	}

	/**
	 * Set a function module bit and mark it as reserved from data masking.
	 *
	 * @param array $matrix
	 * @param array $isFunction
	 * @param int $row
	 * @param int $col
	 * @param int $bit
	 * @return void
	 */
	protected function setFunctionModule(&$matrix, &$isFunction, $row, $col, $bit) {
		$matrix[$row][$col] = $bit ? 1 : 0;
		$isFunction[$row][$col] = true;
	}

	/**
	 * Draw the 15-bit error correction level and mask pattern format information.
	 *
	 * @param array $matrix
	 * @param int $ecIndicator
	 * @param int $mask
	 * @return void
	 */
	protected function drawFormatBits(&$matrix, $ecIndicator, $mask) {
		$dim = count($matrix);
		$data = ($ecIndicator << 3) | $mask;
		$rem = $data;
		for ($i = 0; $i < 10; $i++) {
			$rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
		}
		$bits = (($data << 10) | $rem) ^ 0x5412;

		// First copy around top-left finder (ISO/IEC 18004: bit 14 MSB at (8,0) .. bit 0 LSB at (0,8))
		for ($i = 0; $i <= 5; $i++) {
			$matrix[8][$i] = ($bits >> (14 - $i)) & 1;
		}
		$matrix[8][7] = ($bits >> 8) & 1;
		$matrix[8][8] = ($bits >> 7) & 1;
		$matrix[7][8] = ($bits >> 6) & 1;
		for ($i = 9; $i < 15; $i++) {
			$matrix[14 - $i][8] = ($bits >> (14 - $i)) & 1;
		}

		// Second copy along bottom-left and top-right (ISO/IEC 18004: bit 0 at (8,dim-1), bit 14 at (dim-1,8))
		for ($i = 0; $i < 8; $i++) {
			$matrix[8][$dim - 1 - $i] = ($bits >> $i) & 1;
		}
		for ($i = 8; $i < 15; $i++) {
			$matrix[$dim - 15 + $i][8] = ($bits >> $i) & 1;
		}
	}

	/**
	 * Zig-zag placement of interleaved data + EC bits.
	 *
	 * @param array &$matrix
	 * @param array &$isFunction
	 * @param int[] $codewords
	 * @return void
	 */
	protected function placeCodewords(&$matrix, &$isFunction, $codewords) {
		$dim = count($matrix);
		$bitIdx = 0;
		$totalBits = count($codewords) * 8;

		for ($right = $dim - 1; $right >= 1; $right -= 2) {
			if ($right === 6) {
				$right = 5;
			}
			for ($vert = 0; $vert < $dim; $vert++) {
				for ($j = 0; $j < 2; $j++) {
					$col = $right - $j;
					$upward = ((($right + 1) & 2) === 0);
					$row = $upward ? ($dim - 1 - $vert) : $vert;
					if (!$isFunction[$row][$col] && $bitIdx < $totalBits) {
						$byte = $codewords[intdiv($bitIdx, 8)];
						$bit = ($byte >> (7 - ($bitIdx % 8))) & 1;
						$matrix[$row][$col] = $bit;
						$bitIdx++;
					}
				}
			}
		}
	}

	/**
	 * Apply one of the 8 standard ISO QR mask formulas to non-function modules.
	 *
	 * @param array &$matrix
	 * @param array &$isFunction
	 * @param int $mask
	 * @return void
	 */
	protected function applyMask(&$matrix, &$isFunction, $mask) {
		$dim = count($matrix);
		for ($r = 0; $r < $dim; $r++) {
			for ($c = 0; $c < $dim; $c++) {
				if ($isFunction[$r][$c]) {
					continue;
				}
				$invert = false;
				switch ($mask) {
					case 0:
						$invert = (($r + $c) % 2 === 0);
						break;
					case 1:
						$invert = ($r % 2 === 0);
						break;
					case 2:
						$invert = ($c % 3 === 0);
						break;
					case 3:
						$invert = (($r + $c) % 3 === 0);
						break;
					case 4:
						$invert = (((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0);
						break;
					case 5:
						$invert = ((($r * $c) % 2 + ($r * $c) % 3) === 0);
						break;
					case 6:
						$invert = ((((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0);
						break;
					case 7:
						$invert = ((((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0);
						break;
				}
				if ($invert) {
					$matrix[$r][$c] ^= 1;
				}
			}
		}
	}

	/**
	 * Compute ISO/IEC 18004 mask penalty score.
	 *
	 * @param array $matrix
	 * @return int
	 */
	protected function calculatePenalty($matrix) {
		$dim = count($matrix);
		$penalty = 0;

		// Rule 1: Adjacent runs >= 5 in rows and columns
		for ($r = 0; $r < $dim; $r++) {
			$runColor = $matrix[$r][0];
			$runLen = 1;
			for ($c = 1; $c < $dim; $c++) {
				if ($matrix[$r][$c] === $runColor) {
					$runLen++;
					if ($runLen === 5) {
						$penalty += 3;
					} elseif ($runLen > 5) {
						$penalty += 1;
					}
				} else {
					$runColor = $matrix[$r][$c];
					$runLen = 1;
				}
			}
		}
		for ($c = 0; $c < $dim; $c++) {
			$runColor = $matrix[0][$c];
			$runLen = 1;
			for ($r = 1; $r < $dim; $r++) {
				if ($matrix[$r][$c] === $runColor) {
					$runLen++;
					if ($runLen === 5) {
						$penalty += 3;
					} elseif ($runLen > 5) {
						$penalty += 1;
					}
				} else {
					$runColor = $matrix[$r][$c];
					$runLen = 1;
				}
			}
		}

		// Rule 2: 2x2 blocks of identical color
		for ($r = 0; $r < $dim - 1; $r++) {
			for ($c = 0; $c < $dim - 1; $c++) {
				$color = $matrix[$r][$c];
				if ($color === $matrix[$r][$c + 1] && $color === $matrix[$r + 1][$c] && $color === $matrix[$r + 1][$c + 1]) {
					$penalty += 3;
				}
			}
		}

		// Rule 4: Dark/light module balance
		$dark = 0;
		for ($r = 0; $r < $dim; $r++) {
			for ($c = 0; $c < $dim; $c++) {
				$dark += $matrix[$r][$c];
			}
		}
		$total = $dim * $dim;
		$k = (int) floor(abs(($dark * 20) - ($total * 10)) / $total);
		$penalty += $k * 10;

		return $penalty;
	}

	/**
	 * Pure-PHP grayscale PNG encoder fallback using standard zlib compression.
	 *
	 * @param array $matrix
	 * @param int $pixelDim
	 * @param int $moduleSize
	 * @param int $margin
	 * @return string Raw PNG binary bytes
	 */
	protected function encodeRawGrayscalePng($matrix, $pixelDim, $moduleSize, $margin) {
		$size = count($matrix);
		$scanlines = '';
		for ($py = 0; $py < $pixelDim; $py++) {
			$scanlines .= "\x00"; // Filter type 0 (None)
			$mr = intdiv($py, $moduleSize) - $margin;
			$rowBytes = '';
			for ($px = 0; $px < $pixelDim; $px++) {
				$mc = intdiv($px, $moduleSize) - $margin;
				$isDark = ($mr >= 0 && $mr < $size && $mc >= 0 && $mc < $size && $matrix[$mr][$mc] === 1);
				$rowBytes .= $isDark ? "\x0F" : "\xFF";
			}
			$scanlines .= $rowBytes;
		}

		$ihdr = pack('NNCCCCC', $pixelDim, $pixelDim, 8, 0, 0, 0, 0);
		$idat = gzcompress($scanlines, 6);

		return "\x89PNG\r\n\x1a\n"
			. $this->buildPngChunk('IHDR', $ihdr)
			. $this->buildPngChunk('IDAT', $idat)
			. $this->buildPngChunk('IEND', '');
	}

	/**
	 * Build a binary PNG chunk with length prefix, 4-byte type, data payload, and CRC-32 checksum.
	 *
	 * @param string $type
	 * @param string $data
	 * @return string
	 */
	protected function buildPngChunk($type, $data) {
		return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
	}
}
