<?php

require_once __DIR__ . '/lib/geekbench_cache.php';

/**
 * geekbench_controller class
 *
 * @package munkireport
 * @author AvB
 **/
class Geekbench_controller extends Module_controller
{
    /**
     * Normalize an Apple GPU/chip label for Mac-list coverage checks.
     * "Apple M3 Ultra @ 4.0 GHz (...)" and "Apple M3 Ultra GPU" both become "apple m3 ultra".
     */
    private function appleChipKeyFromText($text)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }
        if (stripos($text, 'Estimated ') === 0) {
            $text = substr($text, 10);
        }
        $chip = explode('@', $text, 2)[0];
        $chip = preg_replace('/\s*\(.*$/', '', $chip);
        $chip = preg_replace('/\s+GPU$/i', '', trim($chip));
        $chip = preg_replace('/\s+/', ' ', trim($chip));
        if (!preg_match('/^Apple\s+[AM]\d+/i', $chip)) {
            return null;
        }

        return strtolower($chip);
    }

    /**
     * Raise a running max from a Mac/placeholder row unless $fillGapsOnly and
     * this Apple chip already has a stat from an earlier source.
     */
    private function raiseMaxIfAllowed($fillGapsOnly, $chipKey, array &$covered, $value, &$max, &$model, &$desc, &$samples, $device)
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return;
        }
        if ($fillGapsOnly && $chipKey && isset($covered[$chipKey])) {
            return;
        }
        if ($value > $max) {
            $max = $value;
            $model = $device->name ?? null;
            $desc = $device->description ?? null;
            $n = isset($device->samples) ? (int) $device->samples : 0;
            $samples = $n > 0 ? $n : null;
        }
        if ($chipKey) {
            $covered[$chipKey] = true;
        }
    }

    /**
     * Skip datacenter/HPC GPU names in the admin "non-Apple" maxima.
     * Prefix match so H100L / L40S / A100-80G are excluded; A4000 is kept.
     */
    private function isHpcGpuName($name)
    {
        $name = (string) $name;
        if ($name === '') {
            return true;
        }
        if (preg_match('/\b(SXM\d*|Tesla|HGX|TPU|Gaudi|Instinct|NVL)\b/i', $name)) {
            return true;
        }
        if (preg_match('/\b(H100|H200|B200|B300|A100|A40|A30|A10|L40|L20|MI\d{3})(?![0-9])/i', $name)) {
            return true;
        }
        if (preg_match('/\b(Server Edition|Datacenter|Data Center)\b/i', $name)) {
            return true;
        }
        return false;
    }

    /**
     * Raise the main Metal/OpenCL max from GPU JSON Apple chips that are not
     * already scored in the Mac list. Grey-row max stays non-Apple, non-HPC.
     */
    private function applyGpuJsonToMaxima($devices, $macChips, &$mainScore, &$mainModel, &$mainDesc, &$mainSamples, &$fallbackScore, &$fallbackModel, &$fallbackSamples)
    {
        if (!is_array($devices)) {
            return;
        }
        foreach ($devices as $device) {
            $name = $device->name ?? '';
            $score = isset($device->score) ? (int) $device->score : 0;
            if ($name === '' || $score <= 0) {
                continue;
            }
            $n = isset($device->samples) ? (int) $device->samples : 0;
            $sampleCount = $n > 0 ? $n : null;
            $appleKey = $this->appleChipKeyFromText($name);
            if ($appleKey !== null) {
                if (!isset($macChips[$appleKey]) && $score > $mainScore) {
                    $mainScore = $score;
                    $mainModel = $name;
                    $desc = trim((string) ($device->description ?? ''));
                    $mainDesc = $desc !== '' ? $desc : $name;
                    $mainSamples = $sampleCount;
                }
                continue;
            }
            if ($this->isHpcGpuName($name)) {
                continue;
            }
            if ($score > $fallbackScore) {
                $fallbackScore = $score;
                $fallbackModel = $name;
                $fallbackSamples = $sampleCount;
            }
        }
    }

    public function __construct()
    {
        $this->module_path = dirname(__FILE__);
    }

    /**
     * Default method
     *
     * @author AvB
     **/
    public function index()
    {
        echo "You've loaded the geekbench module!";
    }
    
    public function admin()
    {
        if (! $this->authorized('global')) {
            jsonError('You need to be admin', 403);
        }

        $obj = new View();
        $obj->view('geekbench_admin', [], $this->module_path.'/views/');
    }
        
    /**
     * Force data pull from Geekbench
     *
     * @return void
     * @author tuxudo
     **/
    public function update_cached_jsons()
    {
        require_post();
        if (! $this->authorized('global')) {
            jsonView(['error' => 'Not authorized'], 403);
            return;
        }

        $fetched = geekbench_fetch_benchmarks_from_remote_or_local();

        if (!$fetched['ok']) {
            geekbench_mark_cache_failed();
            jsonView(['status' => 0, 'cache_source' => 'failed']);
            return;
        }

        geekbench_save_benchmarks_cache(
            $fetched['mac'],
            $fetched['opencl'],
            $fetched['metal'],
            $fetched['cache_source']
        );
        jsonView(['status' => 1, 'cache_source' => $fetched['cache_source']]);
    }
    
    /**
     * Pull in Geekbench data for all serial numbers :D
     *
     * GET with no serial: list of serials in the current machine-group filter.
     * POST with serials[]: rematch a chunk (JSON decoded once per request).
     * GET with a serial: rematch one machine (kept for compatibility).
     *
     * @return void
     * @author tuxudo
     **/
    public function pull_all_geekbench_data($incoming_serial = '')
    {
        if (! $this->authorized('global')) {
            jsonView(['error' => 'Not authorized'], 403);
            return;
        }

        $incoming_serial = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $incoming_serial);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $raw_serials = $_POST['serials'] ?? [];
            if (is_string($raw_serials)) {
                $decoded = json_decode($raw_serials, true);
                $serials = is_array($decoded) ? $decoded : [];
            } elseif (is_array($raw_serials)) {
                $serials = $raw_serials;
            } else {
                $serials = [];
            }
            $serials = array_values(array_filter(array_map('strval', $serials)));
            $serials = array_slice($serials, 0, 50);
            if (!$serials) {
                jsonView(['status' => 0, 'results' => [], 'error' => 'No serials']);
                return;
            }
            set_time_limit(120);

            $results = [];
            foreach ($serials as $serial) {
                $results[] = $this->process_one_geekbench_serial($serial);
            }
            jsonView(['status' => 1, 'results' => $results]);
            return;
        }

        if ($incoming_serial == '') {
            // Read-only serial list for the admin pull-all UI
            $machine = new Geekbench_model();
            $filter = get_machine_group_filter();

            $sql = "SELECT machine.serial_number
                    FROM machine
                    LEFT JOIN reportdata USING (serial_number)
                    $filter";

            $out = array();
            foreach ($machine->query($sql) as $serialobj) {
                $out[] = $serialobj->serial_number;
            }
            jsonView($out);
            return;
        }

        // Single-serial rematch must be POST (CSRF)
        require_post();
        set_time_limit(15);
        jsonView($this->process_one_geekbench_serial($incoming_serial));
    }

    /**
     * Rematch one serial against cached Geekbench scores.
     *
     * @param string $serial
     * @return array
     */
    private function process_one_geekbench_serial($serial)
    {
        $serial = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $serial);
        if ($serial === '') {
            return ['serial' => '', 'process_status' => 'Skipping machine, does not exist'];
        }

        if (!authorized_for_serial($serial)) {
            return ['serial' => $serial, 'process_status' => 'Not authorized'];
        }

        $queryobj = new Geekbench_model();
        $sql = "SELECT machine_desc, machine_model FROM `machine` WHERE serial_number = ?";
        $machine_data = $queryobj->query($sql, [$serial]);
        $machine_desc = isset($machine_data[0]) ? ($machine_data[0]->machine_desc ?? '') : '';
        $machine_model = isset($machine_data[0]) ? ($machine_data[0]->machine_model ?? '') : '';

        $desc_lower = strtolower($machine_desc);
        $model_lower = strtolower($machine_model);
        if (strpos($desc_lower, 'virtual machine') !== false
            || strpos($model_lower, 'vmware') !== false
            || strpos($model_lower, 'parallels') !== false
            || strpos($model_lower, 'virtualbox') !== false
            || strpos($model_lower, 'qemu') !== false) {
            return ['serial' => $serial, 'process_status' => 'Virtual machine skipped'];
        }

        if ($machine_model == '' || $machine_model == null) {
            return ['serial' => $serial, 'process_status' => 'Skipping machine, does not exist'];
        }

        $geekbench = new Geekbench_model($serial);
        $geekbench->process();
        if ($geekbench->rs['score'] == '' || $geekbench->rs['score'] == null) {
            return ['serial' => $serial, 'process_status' => 'Machine not matched'];
        }

        return ['serial' => $serial, 'process_status' => 'Machine processed'];
    }

    /**
     * Force data pull from Geekbench
     *
     * @return void
     * @author tuxudo
     **/
    public function recheck_geekbench($serial = '')
    {
        require_post();
        $serial = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $serial);
        if ($serial === '' || !authorized_for_serial($serial)) {
            jsonView(['status' => 0]);
            return;
        }

        $geekbench = new Geekbench_model($serial);
        $geekbench->process();

        $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($is_ajax) {
            jsonView([
                'status' => 1,
                'data' => $geekbench->rs,
            ]);
            return;
        }

        redirect("clients/detail/$serial#tab_geekbench-tab");
    }

    /**
     * Retrieve data in json format
     *
     **/
    public function get_data($serial_number = '')
    {
        $serial_number = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $serial_number);
        // Fill empty/stale scores when the tab loads (machine inventory usually exists by then).
        Geekbench_model::maybe_rematch_if_needed($serial_number);
        $geekbench = new Geekbench_model($serial_number);
        jsonView($geekbench->rs);
    }
    
    /**
     * Get maximum scores from cached benchmark data
     *
     * @return void
     * @author tuxudo
     **/
    public function get_max_scores()
    {
        // Initialize result array with default values
        $result = [
            'score' => 1000,
            'multiscore' => 10000,
            'metal_score' => 100000,
            'opencl_score' => 100000,
            'cuda_score' => 100000,
            // Include owning models/descriptions for admin display
            'score_model' => null,
            'multiscore_model' => null,
            'metal_model' => null,
            'opencl_model' => null,
            'score_desc' => null,
            'multiscore_desc' => null,
            'metal_desc' => null,
            'opencl_desc' => null,
            'score_samples' => null,
            'multiscore_samples' => null,
            'metal_samples' => null,
            'opencl_samples' => null,
            'fallback_metal_samples' => null,
            'fallback_opencl_samples' => null,
            // Fallback JSON maxima
            'fallback_metal_score' => 100000,
            'fallback_opencl_score' => 100000,
            'fallback_metal_model' => null,
            'fallback_opencl_model' => null,
            'ai_score' => 100000,
            'ai_model' => null,
            'ai_desc' => null,
            'ai_samples' => null,
            'placeholders_checksum' => null,
            'ai_checksum' => null,
            'max_scores_version' => 7,
        ];
        
        try {
            // Check if we already have cached max scores and when they were last updated
            $cached_max_scores = munkireport\models\Cache::select('value', 'timestamp')
                ->where('module', 'geekbench')
                ->where('property', 'max_scores')
                ->first();
                
            // Get the timestamp of when the Mac benchmarks were last updated
            $mac_benchmarks_timestamp = munkireport\models\Cache::select('timestamp')
                ->where('module', 'geekbench')
                ->where('property', 'mac_benchmarks')
                ->value('timestamp');
            
            // If we have cached max scores and they're newer than the Mac benchmarks data,
            // use the cached values instead of recalculating
            if ($cached_max_scores && 
                $mac_benchmarks_timestamp && 
                $cached_max_scores->timestamp >= $mac_benchmarks_timestamp) {
                
                // Use the cached max scores
                $cached_values = json_decode($cached_max_scores->value, true);
                if (is_array($cached_values)) {
                    // Backward compatibility: ensure the new model fields exist; otherwise, force recalculation
                    $requiredKeys = ['score','multiscore','metal_score','opencl_score'];
                    $modelKeys = ['score_model','multiscore_model','metal_model','opencl_model'];
                    $hasAllRequired = true;
                    foreach ($requiredKeys as $k) { if (!array_key_exists($k, $cached_values)) { $hasAllRequired = false; break; } }
                    $hasModelKeys = true;
                    foreach ($modelKeys as $k) { if (!array_key_exists($k, $cached_values)) { $hasModelKeys = false; break; } }
                    $placeholders_ok = array_key_exists('placeholders_checksum', $cached_values)
                        && $cached_values['placeholders_checksum'] === geekbench_placeholders_checksum();
                    $ai_ok = array_key_exists('ai_checksum', $cached_values)
                        && $cached_values['ai_checksum'] === geekbench_ai_checksum()
                        && array_key_exists('ai_score', $cached_values);
                    // Return the cache if core score keys are valid and placeholders/AI match.
                    // Fallback keys are admin-only; missing them doesn't require a full recompute.
                    if ($hasAllRequired && $hasModelKeys && $placeholders_ok && $ai_ok
                        && isset($cached_values['max_scores_version'])
                        && (int) $cached_values['max_scores_version'] >= 7) {
                        return jsonView($cached_values);
                    }
                    // else fall through to recompute with model names
                }
            }
            
            // If we don't have cached max scores or they're outdated, calculate them
            
            // Retrieve the benchmarks JSON from the database, falling back to data/ files
            $mac_benchmarks_json = geekbench_load_cached_or_local_benchmarks_json('mac_benchmarks', 'mac-benchmarks.json');
            $opencl_benchmarks_json = geekbench_load_cached_or_local_benchmarks_json('opencl_benchmarks', 'opencl-benchmarks.json');
            $metal_benchmarks_json = geekbench_load_cached_or_local_benchmarks_json('metal_benchmarks', 'metal-benchmarks.json');

            $max_score = 0;
            $max_multiscore = 0;
            $max_metal_score = 0;
            $max_opencl_score = 0;
            $max_score_model = null; $max_score_desc = null; $max_score_samples = null;
            $max_multiscore_model = null; $max_multiscore_desc = null; $max_multiscore_samples = null;
            $max_metal_model = null; $max_metal_desc = null; $max_metal_samples = null;
            $max_opencl_model = null; $max_opencl_desc = null; $max_opencl_samples = null;
            $score_chips = [];
            $multi_chips = [];
            $mac_metal_chips = [];
            $mac_opencl_chips = [];

            // 1) Mac JSON
            if ($mac_benchmarks_json) {
                $benchmarks = json_decode($mac_benchmarks_json);
                if (is_object($benchmarks) && isset($benchmarks->devices) && is_array($benchmarks->devices)) {
                    foreach ($benchmarks->devices as $device) {
                        $chipKey = $this->appleChipKeyFromText($device->description ?? '');
                        $this->raiseMaxIfAllowed(false, $chipKey, $score_chips, $device->score ?? null, $max_score, $max_score_model, $max_score_desc, $max_score_samples, $device);
                        $this->raiseMaxIfAllowed(false, $chipKey, $multi_chips, $device->multicore_score ?? null, $max_multiscore, $max_multiscore_model, $max_multiscore_desc, $max_multiscore_samples, $device);
                        $this->raiseMaxIfAllowed(false, $chipKey, $mac_metal_chips, $device->metal ?? null, $max_metal_score, $max_metal_model, $max_metal_desc, $max_metal_samples, $device);
                        $this->raiseMaxIfAllowed(false, $chipKey, $mac_opencl_chips, $device->opencl ?? null, $max_opencl_score, $max_opencl_model, $max_opencl_desc, $max_opencl_samples, $device);
                    }
                }
            }

            // 2) Placeholders — only chips with no Mac JSON stat yet
            foreach (geekbench_load_placeholder_mac_devices() as $device) {
                $chipKey = $this->appleChipKeyFromText($device->description ?? '');
                $this->raiseMaxIfAllowed(true, $chipKey, $score_chips, $device->score ?? null, $max_score, $max_score_model, $max_score_desc, $max_score_samples, $device);
                $this->raiseMaxIfAllowed(true, $chipKey, $multi_chips, $device->multicore_score ?? null, $max_multiscore, $max_multiscore_model, $max_multiscore_desc, $max_multiscore_samples, $device);
                $this->raiseMaxIfAllowed(true, $chipKey, $mac_metal_chips, $device->metal ?? null, $max_metal_score, $max_metal_model, $max_metal_desc, $max_metal_samples, $device);
                $this->raiseMaxIfAllowed(true, $chipKey, $mac_opencl_chips, $device->opencl ?? null, $max_opencl_score, $max_opencl_model, $max_opencl_desc, $max_opencl_samples, $device);
            }

            if ($max_score > 0) {
                $result['score'] = $max_score;
                $result['score_model'] = $max_score_model;
                $result['score_desc'] = $max_score_desc;
                $result['score_samples'] = $max_score_samples;
            }
            if ($max_multiscore > 0) {
                $result['multiscore'] = $max_multiscore;
                $result['multiscore_model'] = $max_multiscore_model;
                $result['multiscore_desc'] = $max_multiscore_desc;
                $result['multiscore_samples'] = $max_multiscore_samples;
            }

            // 3) Metal/OpenCL JSON — Apple chips missing from Mac JSON and placeholders.
            // Grey rows stay non-Apple, non-HPC.
            $fallback_metal_score = 0;
            $fallback_metal_model = null;
            $fallback_metal_samples = null;
            $fallback_opencl_score = 0;
            $fallback_opencl_model = null;
            $fallback_opencl_samples = null;

            if ($metal_benchmarks_json) {
                $metal = json_decode($metal_benchmarks_json);
                if (is_object($metal) && isset($metal->devices) && is_array($metal->devices)) {
                    $this->applyGpuJsonToMaxima(
                        $metal->devices,
                        $mac_metal_chips,
                        $max_metal_score,
                        $max_metal_model,
                        $max_metal_desc,
                        $max_metal_samples,
                        $fallback_metal_score,
                        $fallback_metal_model,
                        $fallback_metal_samples
                    );
                }
            }
            if ($opencl_benchmarks_json) {
                $opencl = json_decode($opencl_benchmarks_json);
                if (is_object($opencl) && isset($opencl->devices) && is_array($opencl->devices)) {
                    $this->applyGpuJsonToMaxima(
                        $opencl->devices,
                        $mac_opencl_chips,
                        $max_opencl_score,
                        $max_opencl_model,
                        $max_opencl_desc,
                        $max_opencl_samples,
                        $fallback_opencl_score,
                        $fallback_opencl_model,
                        $fallback_opencl_samples
                    );
                }
            }

            if ($max_metal_score > 0) {
                $result['metal_score'] = $max_metal_score;
                $result['metal_model'] = $max_metal_model;
                $result['metal_desc'] = $max_metal_desc;
                $result['metal_samples'] = $max_metal_samples;
            }
            if ($max_opencl_score > 0) {
                $result['opencl_score'] = $max_opencl_score;
                $result['opencl_model'] = $max_opencl_model;
                $result['opencl_desc'] = $max_opencl_desc;
                $result['opencl_samples'] = $max_opencl_samples;
            }
            if ($fallback_metal_score > 0) {
                $result['fallback_metal_score'] = $fallback_metal_score;
                $result['fallback_metal_model'] = $fallback_metal_model;
                $result['fallback_metal_samples'] = $fallback_metal_samples;
            }
            if ($fallback_opencl_score > 0) {
                $result['fallback_opencl_score'] = $fallback_opencl_score;
                $result['fallback_opencl_model'] = $fallback_opencl_model;
                $result['fallback_opencl_samples'] = $fallback_opencl_samples;
            }

            // 4) Geekbench AI Neural Engine Quantized (local chip averages)
            $max_ai_score = 0;
            $max_ai_model = null;
            $max_ai_samples = null;
            foreach (geekbench_load_ai_neural_engine_by_chip() as $chip => $row) {
                $q = isset($row->quantized) ? (int) $row->quantized : 0;
                if ($q > $max_ai_score) {
                    $max_ai_score = $q;
                    $max_ai_model = $chip;
                    $max_ai_samples = isset($row->samples) ? (int) $row->samples : null;
                }
            }
            if ($max_ai_score > 0) {
                $result['ai_score'] = $max_ai_score;
                $result['ai_model'] = $max_ai_model;
                $result['ai_desc'] = $max_ai_model
                    ? ($max_ai_model . ' · Core ML Neural Engine · Quantized')
                    : null;
                $result['ai_samples'] = $max_ai_samples;
            }
            
            $result['placeholders_checksum'] = geekbench_placeholders_checksum();
            $result['ai_checksum'] = geekbench_ai_checksum();
            
            // Cache the calculated max scores (Mac JSON, then placeholders, then GPU lists)
            $current_time = time();
            munkireport\models\Cache::updateOrCreate(
                ['module' => 'geekbench', 'property' => 'max_scores'],
                ['value' => json_encode($result), 'timestamp' => $current_time]
            );
            
        } catch (Exception $e) {
            // If an error occurs, use default values
        }
        
        jsonView($result);
    }
    
    /**
     * Get count of models in the JSON cache
     *
     * @return void
     * @author tuxudo
     **/
    public function get_model_count()
    {
        $result = [
            'mac_count' => 0,
            'opencl_count' => 0,
            'metal_count' => 0,
            'total_count' => 0,
            'last_updated' => 0,
            'last_source' => 'unknown'
        ];
        
        try {
            // Get the last time cached Geekbench JSON data was pulled
            $last_cache_pull = munkireport\models\Cache::select('value')
                ->where('module', 'geekbench')
                ->where('property', 'last_cache_pull')
                ->value('value');
                
            if ($last_cache_pull) {
                $result['last_updated'] = $last_cache_pull;
            }

            $last_cache_source = munkireport\models\Cache::select('value')
                ->where('module', 'geekbench')
                ->where('property', 'last_cache_source')
                ->value('value');
            if ($last_cache_source) {
                $result['last_source'] = $last_cache_source;
            }
            
            $mac_benchmarks_json = geekbench_load_cached_or_local_benchmarks_json('mac_benchmarks', 'mac-benchmarks.json');
            $opencl_benchmarks_json = geekbench_load_cached_or_local_benchmarks_json('opencl_benchmarks', 'opencl-benchmarks.json');
            $metal_benchmarks_json = geekbench_load_cached_or_local_benchmarks_json('metal_benchmarks', 'metal-benchmarks.json');
            
            // Count Mac models
            if ($mac_benchmarks_json) {
                $benchmarks = json_decode($mac_benchmarks_json);
                if (is_object($benchmarks) && isset($benchmarks->devices) && is_array($benchmarks->devices)) {
                    $result['mac_count'] = count($benchmarks->devices);
                }
            }
            
            // Count OpenCL models
            if ($opencl_benchmarks_json) {
                $benchmarks = json_decode($opencl_benchmarks_json);
                if (is_object($benchmarks) && isset($benchmarks->devices) && is_array($benchmarks->devices)) {
                    $result['opencl_count'] = count($benchmarks->devices);
                }
            }
            
            // Count Metal models
            if ($metal_benchmarks_json) {
                $benchmarks = json_decode($metal_benchmarks_json);
                if (is_object($benchmarks) && isset($benchmarks->devices) && is_array($benchmarks->devices)) {
                    $result['metal_count'] = count($benchmarks->devices);
                }
            }
            
            // Calculate total count
            $result['total_count'] = $result['mac_count'] + $result['opencl_count'] + $result['metal_count'];
            
            // Return the counts
            jsonView($result);
            return;
            
        } catch (Exception $e) {
            // Return empty result on error
            jsonView($result);
        }
    }

    /**
     * Get single core score stats by model for bargraph widget
     *
     * @return void
     * @author tuxudo
     **/
    public function get_single_core_stats()
    {
        $this->outputScoreStatsByColumn('score');
    }

    /**
     * Get multi core score stats by model for bargraph widget
     *
     * @return void
     * @author tuxudo
     **/
    public function get_multi_core_stats()
    {
        $this->outputScoreStatsByColumn('multiscore');
    }

    /**
     * Get metal score stats by model for bargraph widget
     *
     * @return void
     * @author tuxudo
     **/
    public function get_metal_stats()
    {
        $this->outputScoreStatsByColumn('metal_score');
    }

    /**
     * Get Geekbench AI Neural Engine (Quantized) score stats by model for bargraph widget
     *
     * @return void
     **/
    public function get_ai_stats()
    {
        $this->outputScoreStatsByColumn('ai_score');
    }

    /**
     * Average scores grouped by model + description for bargraph widgets.
     *
     * @param string $column Whitelisted geekbench score column
     * @return void
     */
    private function outputScoreStatsByColumn($column)
    {
        $allowed = ['score', 'multiscore', 'metal_score', 'ai_score'];
        if (!in_array($column, $allowed, true)) {
            jsonView([]);
            return;
        }

        $geekbench = new Geekbench_model();
        $out = [];

        try {
            $sql = "SELECT geekbench.model_name, geekbench.description, AVG(geekbench.$column) as avg_score, MAX(geekbench.$column) as max_score, COUNT(*) as count
                    FROM geekbench
                    INNER JOIN machine ON geekbench.serial_number = machine.serial_number
                    INNER JOIN reportdata ON geekbench.serial_number = reportdata.serial_number
                    WHERE geekbench.$column IS NOT NULL AND geekbench.$column > 0
                    AND geekbench.model_name IS NOT NULL AND geekbench.model_name != '' AND geekbench.model_name != 'Unknown'
                    ".get_machine_group_filter('AND')."
                    GROUP BY geekbench.model_name, geekbench.description
                    ORDER BY avg_score DESC";

            foreach ($geekbench->query($sql) as $row) {
                $out[] = $this->formatScoreStatRow($row);
            }

            jsonView($out);
        } catch (Exception $e) {
            jsonView([]);
        }
    }

    /**
     * Build a bargraph label that distinguishes CPU/GPU variants of the same model.
     *
     * @param object $row
     * @return array{label:string,label_parts:array,count:int}
     */
    private function formatScoreStatRow($row)
    {
        $model_name = $row->model_name ?? 'Unknown';
        $model_name = str_replace(['*', '†', ' (est)'], '', $model_name);
        $model_name = str_replace('-inch', '"', $model_name);
        $description = $row->description ?? '';

        $label = $model_name;
        $cpu_identifier = '';
        $cpu_cores = '';
        $gpu_cores = '';

        if ($description !== '') {
            if (preg_match('/(i[3579]-\d+[A-Za-z0-9]*)/i', $description, $matches)) {
                $cpu_identifier = trim($matches[1]);
            }
            if ($cpu_identifier === '') {
                $cleaned = $description;
                $cleaned = preg_replace('/Intel\s*/i', '', $cleaned);
                $cleaned = preg_replace('/\(R\)/i', '', $cleaned);
                $cleaned = preg_replace('/\(TM\)/i', '', $cleaned);
                $cleaned = preg_replace('/Core\s*/i', '', $cleaned);
                $cleaned = preg_replace('/CPU\s*/i', '', $cleaned);
                $cleaned = preg_replace('/\s+/', ' ', $cleaned);
                $cleaned = trim($cleaned);
                if (preg_match('/(i[3579]-\d+[A-Za-z0-9]*)/i', $cleaned, $matches)) {
                    $cpu_identifier = trim($matches[1]);
                }
                if ($cpu_identifier === '' && strpos($cleaned, '@') !== false) {
                    $parts = explode('@', $cleaned);
                    $cpu_part = trim($parts[0]);
                    if (preg_match('/(i[3579]-\d+[A-Za-z0-9]*)/i', $cpu_part, $matches)) {
                        $cpu_identifier = trim($matches[1]);
                    }
                }
            }
            if ($cpu_identifier === '' && preg_match('/(M\d+(?:\s+(?:Pro|Max|Ultra))?)/i', $description, $matches)) {
                $cpu_identifier = trim($matches[1]);
            }

            if (preg_match('/\((\d+)\s*CPU\s+cores/i', $description, $matches)) {
                $cpu_cores = trim($matches[1]);
            }
            if (preg_match('/CPU\s+cores,\s*(\d+)\s*GPU\s+cores\)/i', $description, $matches)) {
                $gpu_cores = trim($matches[1]);
            }
            if ($cpu_cores === '') {
                if (preg_match('/\((\d+)\s+cores?\)/i', $description, $matches)) {
                    $cpu_cores = trim($matches[1]);
                } elseif (preg_match('/\((\d+)cores?\)/i', $description, $matches)) {
                    $cpu_cores = trim($matches[1]);
                } elseif (preg_match('/\((\d+)\s*cores?/i', $description, $matches)) {
                    $cpu_cores = trim($matches[1]);
                } elseif (preg_match('/\((\d+)\)\s*$/i', $description, $matches)) {
                    $cpu_cores = trim($matches[1]);
                }
            }

            $suffix_parts = [];
            if ($cpu_identifier !== '' && strlen($cpu_identifier) < 25 && !preg_match('/Intel|Core|\(R\)|\(TM\)|CPU/i', $cpu_identifier)) {
                $suffix_parts[] = $cpu_identifier;
            }
            if ($cpu_cores !== '' && $gpu_cores !== '') {
                $suffix_parts[] = $cpu_cores . '/' . $gpu_cores;
            } elseif ($cpu_cores !== '') {
                $suffix_parts[] = $cpu_cores;
            }

            if ($suffix_parts) {
                if (substr($model_name, -1) === ')') {
                    $label = rtrim($model_name, ')') . ', ' . implode(', ', $suffix_parts) . ')';
                } else {
                    $label = $model_name . ' (' . implode(', ', $suffix_parts) . ')';
                }
            } elseif ($cpu_identifier !== '' && strlen($cpu_identifier) < 25) {
                if (substr($model_name, -1) === ')') {
                    $label = rtrim($model_name, ')') . ', ' . $cpu_identifier . ')';
                } else {
                    $label = $model_name . ' (' . $cpu_identifier . ')';
                }
            }

            if ($cpu_cores === '' && $cpu_identifier === '' && preg_match('/([A-Za-z][A-Za-z0-9]+-[A-Za-z0-9]+)/', $description, $matches)) {
                if (substr($model_name, -1) === ')') {
                    $label = rtrim($model_name, ')') . ', ' . trim($matches[1]) . ')';
                } else {
                    $label = $model_name . ' (' . trim($matches[1]) . ')';
                }
            }
        }

        $label_parts = ['model' => $model_name, 'cpu' => ''];
        if ($description !== '') {
            $cpu_parts = [];
            if ($cpu_identifier !== '') {
                $cpu_parts[] = $cpu_identifier;
            }
            if ($cpu_cores !== '') {
                $cpu_parts[] = $cpu_cores;
            }
            if ($cpu_parts) {
                $label_parts['cpu'] = '(' . implode(', ', $cpu_parts) . ')';
            }
        }

        return [
            'label' => $label,
            'label_parts' => $label_parts,
            'count' => (int) round($row->avg_score),
        ];
    }
} // END class Geekbench_controller

