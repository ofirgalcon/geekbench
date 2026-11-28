<?php

/**
 * Optional synthetic Mac benchmark rows (same shape as Geekbench API devices).
 * Appended after official devices; matching stops at the first exact hit so
 * official rows win when both exist.
 */

/**
 * Absolute path to placeholder JSON (array of device objects).
 */
function geekbench_placeholder_mac_devices_path()
{
    return dirname(__FILE__) . '/../data/geekbench_placeholder_mac_devices.json';
}

/**
 * MD5 of the placeholder file for cache invalidation; empty string if unreadable.
 */
function geekbench_placeholders_checksum()
{
    $path = geekbench_placeholder_mac_devices_path();
    if (!is_readable($path)) {
        return '';
    }
    $hash = md5_file($path);

    return $hash !== false ? $hash : '';
}

/**
 * Load placeholder device rows as stdClass objects. Invalid entries are skipped.
 *
 * @return array<int, object>
 */
function geekbench_load_placeholder_mac_devices()
{
    $path = geekbench_placeholder_mac_devices_path();
    if (!is_readable($path)) {
        return [];
    }
    $raw = file_get_contents($path);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $row) {
        if (!is_array($row) || !isset($row['name'], $row['description'])) {
            continue;
        }
        $obj = json_decode(json_encode($row));
        if (!is_object($obj)) {
            continue;
        }
        if (!isset($obj->placeholder)) {
            $obj->placeholder = true;
        }
        $out[] = $obj;
    }

    return $out;
}

/**
 * Append placeholder devices after API devices (API matches first).
 *
 * @param object|null $benchmarks Decoded mac-benchmarks root object
 * @return object|null
 */
function geekbench_mac_benchmarks_with_placeholders($benchmarks)
{
    if ($benchmarks === null || !is_object($benchmarks)) {
        return $benchmarks;
    }
    if (!isset($benchmarks->devices) || !is_array($benchmarks->devices)) {
        return $benchmarks;
    }
    foreach (geekbench_load_placeholder_mac_devices() as $device) {
        $benchmarks->devices[] = $device;
    }

    return $benchmarks;
}
