<?php

/**
 * Clean Geekbench / machine CPU description strings for display.
 *
 * Example:
 *   Intel(R) Xeon(R) W-2150B CPU @ 3.00GHz @ 3.0 GHz (10 cores)
 * → Intel Xeon W-2150B @ 3.0 GHz (10 cores)
 *
 * Leaves Apple-style strings like
 *   Apple M1 Pro @ 3.2 GHz (10 CPU cores, 16 GPU cores)
 * intact aside from whitespace normalization (does not strip "CPU cores").
 */

/**
 * @param string|null $description
 * @return string|null
 */
function geekbench_clean_cpu_description($description)
{
    if ($description === null || $description === '') {
        return $description;
    }

    $s = (string) $description;

    $estimated = false;
    if (stripos($s, 'Estimated ') === 0) {
        $estimated = true;
        $s = substr($s, strlen('Estimated '));
    }

    // Core(TM)2 → Core 2 before stripping (TM)
    $s = str_ireplace('(TM)2', ' 2', $s);
    $s = preg_replace('/\((?:R|TM|C)\)/i', '', $s);

    // Drop branding "CPU" before @ or at end — not "CPU cores" inside parentheses
    $s = preg_replace('/\s+CPU\s*(?=@)/i', ' ', $s);
    $s = preg_replace('/\s+CPU\s*$/i', '', $s);

    // Multiple @ segments: keep name before first + last suffix (Geekbench GHz/cores)
    if (substr_count($s, '@') > 1) {
        $parts = explode('@', $s);
        $name = trim($parts[0]);
        $suffix = trim($parts[count($parts) - 1]);
        $s = $name . ' @ ' . $suffix;
    } else {
        $s = preg_replace('/\s*@\s*/', ' @ ', $s);
    }

    $s = preg_replace('/\s+/', ' ', trim($s));

    if ($estimated) {
        $s = 'Estimated ' . $s;
    }

    return $s;
}

/**
 * CPU brand/model only (no frequency), for stitching onto a Geekbench @ suffix.
 *
 * @param string|null $cpu_name
 * @return string
 */
function geekbench_clean_cpu_label($cpu_name)
{
    if ($cpu_name === null || $cpu_name === '') {
        return '';
    }

    $s = (string) $cpu_name;
    if (strpos($s, '@') !== false) {
        $s = explode('@', $s, 2)[0];
    }

    $cleaned = geekbench_clean_cpu_description($s);
    return $cleaned === null ? '' : $cleaned;
}
