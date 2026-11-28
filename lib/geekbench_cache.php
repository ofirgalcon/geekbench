<?php

require_once __DIR__ . '/geekbench_placeholder_devices.php';
require_once __DIR__ . '/geekbench_ai.php';

use munkireport\lib\Request;

/**
 * Shared Geekbench Browser JSON cache helpers (controller + model).
 */

function geekbench_is_valid_benchmarks_json($json)
{
    if (!is_string($json) || $json === '') {
        return false;
    }
    $decoded = json_decode($json);

    return is_object($decoded)
        && isset($decoded->devices)
        && is_array($decoded->devices);
}

function geekbench_data_file_path($filename)
{
    return dirname(__DIR__) . '/data/' . $filename;
}

function geekbench_read_local_benchmarks_json($filename)
{
    $path = geekbench_data_file_path($filename);
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }

    $content = file_get_contents($path);
    if ($content === false) {
        return null;
    }

    return geekbench_is_valid_benchmarks_json($content) ? $content : null;
}

function geekbench_cache_value($property)
{
    return munkireport\models\Cache::select('value')
        ->where('module', 'geekbench')
        ->where('property', $property)
        ->value('value');
}

function geekbench_load_cached_or_local_benchmarks_json($property, $filename)
{
    $json = geekbench_cache_value($property);
    if (geekbench_is_valid_benchmarks_json($json)) {
        return $json;
    }

    return geekbench_read_local_benchmarks_json($filename);
}

function geekbench_resolve_cache_source_status($usedLocalMap)
{
    if (!$usedLocalMap) {
        return 'failed';
    }

    $localCount = 0;
    foreach ($usedLocalMap as $usedLocal) {
        if ($usedLocal) {
            $localCount++;
        }
    }

    if ($localCount === 0) {
        return 'remote';
    }
    if ($localCount === count($usedLocalMap)) {
        return 'local';
    }

    return 'mixed';
}

function geekbench_http_options()
{
    return [
        'http_errors' => false,
        'timeout' => 8,
        'connect_timeout' => 3,
        'headers' => [
            'User-Agent' => 'MunkiReport Geekbench Module (+https://github.com/munkireport/munkireport-php)',
        ],
    ];
}

function geekbench_fetch_one_benchmark($web_request, $url, $filename, $options)
{
    $result = (string) $web_request->get($url, $options);
    $used_local = false;
    if (!geekbench_is_valid_benchmarks_json($result)) {
        $local = geekbench_read_local_benchmarks_json($filename);
        if ($local !== null) {
            $result = $local;
            $used_local = true;
        }
    }

    return [$result, $used_local];
}

/**
 * Remote fetch with local-file fallback. Does not write the cache table.
 *
 * @return array{mac:?string,opencl:?string,metal:?string,used_local:array,cache_source:string,ok:bool}
 */
function geekbench_fetch_benchmarks_from_remote_or_local()
{
    $web_request = new Request();
    $options = geekbench_http_options();

    list($mac, $mac_local) = geekbench_fetch_one_benchmark(
        $web_request,
        'https://browser.geekbench.com/mac-benchmarks.json',
        'mac-benchmarks.json',
        $options
    );
    list($opencl, $opencl_local) = geekbench_fetch_one_benchmark(
        $web_request,
        'https://browser.geekbench.com/opencl-benchmarks.json',
        'opencl-benchmarks.json',
        $options
    );
    list($metal, $metal_local) = geekbench_fetch_one_benchmark(
        $web_request,
        'https://browser.geekbench.com/metal-benchmarks.json',
        'metal-benchmarks.json',
        $options
    );

    $mac_ok = geekbench_is_valid_benchmarks_json($mac);
    $opencl_ok = geekbench_is_valid_benchmarks_json($opencl);
    $metal_ok = geekbench_is_valid_benchmarks_json($metal);

    $used_local = [];
    if ($mac_ok) {
        $used_local['mac'] = $mac_local;
    }
    if ($opencl_ok) {
        $used_local['opencl'] = $opencl_local;
    }
    if ($metal_ok) {
        $used_local['metal'] = $metal_local;
    }

    $ok = $mac_ok && $opencl_ok;

    return [
        'mac' => $mac_ok ? $mac : null,
        'opencl' => $opencl_ok ? $opencl : null,
        'metal' => $metal_ok ? $metal : null,
        'used_local' => $used_local,
        'cache_source' => $ok ? geekbench_resolve_cache_source_status($used_local) : 'failed',
        'ok' => $ok,
    ];
}

function geekbench_save_benchmarks_cache($mac, $opencl, $metal, $cache_source)
{
    $current_time = time();

    munkireport\models\Cache::updateOrCreate(
        ['module' => 'geekbench', 'property' => 'mac_benchmarks'],
        ['value' => $mac, 'timestamp' => $current_time]
    );
    munkireport\models\Cache::updateOrCreate(
        ['module' => 'geekbench', 'property' => 'opencl_benchmarks'],
        ['value' => $opencl, 'timestamp' => $current_time]
    );
    if (geekbench_is_valid_benchmarks_json($metal)) {
        munkireport\models\Cache::updateOrCreate(
            ['module' => 'geekbench', 'property' => 'metal_benchmarks'],
            ['value' => $metal, 'timestamp' => $current_time]
        );
    }
    munkireport\models\Cache::updateOrCreate(
        ['module' => 'geekbench', 'property' => 'last_cache_pull'],
        ['value' => $current_time, 'timestamp' => $current_time]
    );
    munkireport\models\Cache::updateOrCreate(
        ['module' => 'geekbench', 'property' => 'last_cache_source'],
        ['value' => $cache_source, 'timestamp' => $current_time]
    );
    munkireport\models\Cache::updateOrCreate(
        ['module' => 'geekbench', 'property' => 'last_cache_attempt'],
        ['value' => $current_time, 'timestamp' => $current_time]
    );
    munkireport\models\Cache::where('module', 'geekbench')
        ->where('property', 'max_scores')
        ->delete();
}

function geekbench_mark_cache_failed()
{
    $current_time = time();
    munkireport\models\Cache::updateOrCreate(
        ['module' => 'geekbench', 'property' => 'last_cache_source'],
        ['value' => 'failed', 'timestamp' => $current_time]
    );
    munkireport\models\Cache::updateOrCreate(
        ['module' => 'geekbench', 'property' => 'last_cache_attempt'],
        ['value' => $current_time, 'timestamp' => $current_time]
    );
}

function geekbench_should_refresh_cache($last_cache_pull, $last_attempt, $last_source, $current_time)
{
    $stale = ($last_cache_pull === 0 || $current_time > ($last_cache_pull + 86400));
    if (!$stale) {
        return false;
    }
    // Avoid retrying Geekbench Browser on every client check-in when Cloudflare fails.
    if ($last_source === 'failed' && $last_attempt && ($current_time - $last_attempt) < 3600) {
        return false;
    }

    return true;
}

/**
 * Load and decode benchmark JSON once per PHP request.
 *
 * @return array{mac: mixed, opencl: mixed, metal: mixed}
 */
function geekbench_get_decoded_benchmarks()
{
    static $decoded = null;
    if (is_array($decoded)) {
        return $decoded;
    }

    $cacheEntries = munkireport\models\Cache::select('property', 'value')
        ->where('module', 'geekbench')
        ->whereIn('property', [
            'last_cache_pull',
            'last_cache_attempt',
            'last_cache_source',
            'mac_benchmarks',
            'opencl_benchmarks',
            'metal_benchmarks',
        ])
        ->get();
    $cacheMap = [];
    foreach ($cacheEntries as $entry) {
        $cacheMap[$entry->property] = $entry->value;
    }

    $last_cache_pull = isset($cacheMap['last_cache_pull']) ? (int) $cacheMap['last_cache_pull'] : 0;
    $last_attempt = isset($cacheMap['last_cache_attempt']) ? (int) $cacheMap['last_cache_attempt'] : 0;
    $last_source = $cacheMap['last_cache_source'] ?? '';
    $current_time = time();

    $mac_benchmarks_json = null;
    $opencl_benchmarks_json = null;
    $metal_benchmarks_json = null;

    if (geekbench_should_refresh_cache($last_cache_pull, $last_attempt, $last_source, $current_time)) {
        $fetched = geekbench_fetch_benchmarks_from_remote_or_local();
        if ($fetched['ok']) {
            geekbench_save_benchmarks_cache(
                $fetched['mac'],
                $fetched['opencl'],
                $fetched['metal'],
                $fetched['cache_source']
            );
            $mac_benchmarks_json = $fetched['mac'];
            $opencl_benchmarks_json = $fetched['opencl'];
            $metal_benchmarks_json = $fetched['metal'];
        } else {
            geekbench_mark_cache_failed();
        }
    }

    if ($mac_benchmarks_json === null) {
        $mac_benchmarks_json = geekbench_is_valid_benchmarks_json($cacheMap['mac_benchmarks'] ?? null)
            ? $cacheMap['mac_benchmarks']
            : geekbench_read_local_benchmarks_json('mac-benchmarks.json');
        $opencl_benchmarks_json = geekbench_is_valid_benchmarks_json($cacheMap['opencl_benchmarks'] ?? null)
            ? $cacheMap['opencl_benchmarks']
            : geekbench_read_local_benchmarks_json('opencl-benchmarks.json');
        $metal_benchmarks_json = geekbench_is_valid_benchmarks_json($cacheMap['metal_benchmarks'] ?? null)
            ? $cacheMap['metal_benchmarks']
            : geekbench_read_local_benchmarks_json('metal-benchmarks.json');
    } elseif (!geekbench_is_valid_benchmarks_json($metal_benchmarks_json)) {
        $metal_benchmarks_json = geekbench_is_valid_benchmarks_json($cacheMap['metal_benchmarks'] ?? null)
            ? $cacheMap['metal_benchmarks']
            : geekbench_read_local_benchmarks_json('metal-benchmarks.json');
    }

    $benchmarks = json_decode($mac_benchmarks_json);
    $benchmarks = geekbench_mac_benchmarks_with_placeholders($benchmarks);

    $decoded = [
        'mac' => $benchmarks,
        'opencl' => json_decode($opencl_benchmarks_json),
        'metal' => json_decode($metal_benchmarks_json),
    ];

    return $decoded;
}
