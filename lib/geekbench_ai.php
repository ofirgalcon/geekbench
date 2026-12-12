<?php

/**
 * Local Geekbench AI Neural Engine averages (chip-level Quantized headline).
 * File: data/geekbench_ai_neural_engine.json — maintained via get-ai-stats skill.
 */

function geekbench_ai_neural_engine_path()
{
    return dirname(__FILE__) . '/../data/geekbench_ai_neural_engine.json';
}

/**
 * MD5 of the AI JSON for max-score cache invalidation; empty if unreadable.
 */
function geekbench_ai_checksum()
{
    $path = geekbench_ai_neural_engine_path();
    if (!is_readable($path)) {
        return '';
    }
    $hash = md5_file($path);

    return $hash !== false ? $hash : '';
}

/**
 * Normalize an Apple silicon chip label to "Apple M5" / "Apple M5 Pro" /
 * "Apple A18 Pro" form (MacBook Neo uses A18 Pro).
 *
 * @param string $text CPU name, description, or chip field
 * @return string|null
 */
function geekbench_apple_chip_label($text)
{
    if (!is_string($text) || $text === '') {
        return null;
    }
    if (preg_match('/Apple\s+M(\d+)(?:\s+(Pro|Max|Ultra))?/i', $text, $m)) {
        $chip = 'Apple M' . $m[1];
        if (!empty($m[2])) {
            $chip .= ' ' . ucfirst(strtolower($m[2]));
        }

        return $chip;
    }
    // MacBook Neo (and any future A-series Macs); ignore bare "A18" phones via lookup site.
    if (preg_match('/Apple\s+A(\d+)(?:\s+(Pro))?/i', $text, $m)) {
        $chip = 'Apple A' . $m[1];
        if (!empty($m[2])) {
            $chip .= ' ' . ucfirst(strtolower($m[2]));
        }

        return $chip;
    }

    return null;
}

/**
 * Load AI Neural Engine chip rows keyed by normalized chip label.
 *
 * @return array<string, object> chip => {chip, quantized, samples, ...}
 */
function geekbench_load_ai_neural_engine_by_chip()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    $path = geekbench_ai_neural_engine_path();
    if (!is_readable($path)) {
        return $cache;
    }

    $raw = file_get_contents($path);
    if ($raw === false) {
        return $cache;
    }

    $decoded = json_decode($raw);
    if (!is_object($decoded) || !isset($decoded->chips) || !is_array($decoded->chips)) {
        return $cache;
    }

    foreach ($decoded->chips as $row) {
        if (!is_object($row)) {
            continue;
        }
        $chip = geekbench_apple_chip_label($row->chip ?? '');
        if ($chip === null) {
            continue;
        }
        $quantized = isset($row->quantized) ? (int) $row->quantized : 0;
        if ($quantized <= 0) {
            continue;
        }
        $cache[$chip] = $row;
    }

    return $cache;
}

/**
 * Look up Quantized Neural Engine average for a machine CPU string.
 *
 * @param string $cpuRaw
 * @return array{score:?int,samples:?int,chip:?string}
 */
function geekbench_ai_lookup_for_cpu($cpuRaw)
{
    $chip = geekbench_apple_chip_label($cpuRaw);
    if ($chip === null) {
        return ['score' => null, 'samples' => null, 'chip' => null];
    }

    $byChip = geekbench_load_ai_neural_engine_by_chip();
    if (!isset($byChip[$chip])) {
        return ['score' => null, 'samples' => null, 'chip' => $chip];
    }

    $row = $byChip[$chip];

    return [
        'score' => (int) $row->quantized,
        'samples' => isset($row->samples) ? (int) $row->samples : null,
        'chip' => $chip,
    ];
}
