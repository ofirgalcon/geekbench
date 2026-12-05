<?php

require_once __DIR__ . '/lib/geekbench_cache.php';
require_once __DIR__ . '/lib/geekbench_format.php';

use CFPropertyList\CFPropertyList;

class Geekbench_model extends \Model
{
    /** Rematch when last_run is older than this (seconds). */
    const STALE_AFTER_SECONDS = 604800; // 1 week

    public function __construct($serial = '')
    {
        // Call the parent constructor with primary key and table name.
        parent::__construct('id', 'geekbench'); // Primary key, tablename
        
        // Initialize record (rs) fields.
        // Use '' not 0: PHP 8+ makes `0 == ''` false, so core Model::save()
        // would UPDATE id=0 (no-op) instead of INSERT until kissmvc is fixed.
        $this->rs['id'] = '';
        $this->rs['serial_number'] = $serial;
        $this->rs['score'] = null;
        $this->rs['multiscore'] = null;
        $this->rs['model_name'] = null;
        $this->rs['description'] = null;
        $this->rs['samples'] = null;
        $this->rs['cuda_score'] = null;
        $this->rs['cuda_samples'] = null;
        $this->rs['opencl_score'] = null;
        $this->rs['opencl_samples'] = null;
        $this->rs['metal_score'] = null;
        $this->rs['metal_samples'] = null;
        $this->rs['ai_score'] = null;
        $this->rs['ai_samples'] = null;
        $this->rs['gpu_name'] = null;
        $this->rs['last_run'] = null;
        $this->rs['gpu_cores'] = null;

        // If a serial number is provided, attempt to retrieve the record from the database.
        if ($serial) {
            $this->retrieve_record($serial);
        }

        $this->serial_number = $serial;
    }

    /**
     * Rematch scores when missing or older than a week.
     *
     * Used from get_data / admin paths when machine inventory already exists.
     *
     * @param string $serial
     * @return bool True when process() was invoked
     */
    public static function maybe_rematch_if_needed($serial)
    {
        $serial = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $serial);
        if ($serial === '') {
            return false;
        }

        $active = conf('modules');
        if (is_array($active) && ! in_array('geekbench', $active, true)) {
            return false;
        }

        $probe = new self();
        $machine_rows = $probe->query(
            'SELECT machine_model FROM `machine` WHERE serial_number = ? LIMIT 1',
            [$serial]
        );
        $machine_model = isset($machine_rows[0]) ? ($machine_rows[0]->machine_model ?? '') : '';
        if ($machine_model === '' || $machine_model === null) {
            return false;
        }

        $geekbench = new self($serial);
        if (! $geekbench->needs_rematch()) {
            return false;
        }

        $geekbench->process();
        return true;
    }

    /**
     * Whether scores are missing or last_run is older than a week.
     *
     * @return bool
     */
    public function needs_rematch()
    {
        $score = $this->rs['score'] ?? null;
        if ($score === null || $score === '') {
            return true;
        }
        $last_run = (int) ($this->rs['last_run'] ?? 0);
        return ($last_run === 0 || time() > ($last_run + self::STALE_AFTER_SECONDS));
    }

    /**
     * Normalize GPU model the same way process() stores gpu_name.
     *
     * @param string $gpu_model
     * @return string
     */
    private static function normalize_gpu_name($gpu_model)
    {
        return str_replace(
            ['AMD ', 'NVIDIA ', 'Intel ', 'HD Graphics 3000', 'ATI '],
            ['', '', '', 'HD Graphics', ''],
            (string) $gpu_model
        );
    }

    /**
     * Process data sent by postflight
     *
     * @param string data
     * 
     **/
    public function process($data = '')
    {
        // Fast path on client upload: skip heavy rematch when scores are fresh
        // and the GPU model is unchanged (client may upload every check-in).
        if ($data !== '' && ! $this->needs_rematch()) {
            try {
                $parser = new CFPropertyList();
                $parser->parse($data);
                $plist = $parser->toArray();
                $incoming = self::normalize_gpu_name($plist['model'] ?? '');
                $stored = (string) ($this->rs['gpu_name'] ?? '');
                if ($incoming !== '' && $incoming === $stored) {
                    return true;
                }
            } catch (\Throwable $e) {
                // Fall through to full rematch on parse errors.
            }
        }

        // =====================================================
        // MACHINE DATA RETRIEVAL
        // =====================================================
        // Get machine description, model, CPU, and processor count from the machine table.
        $queryobj = $this;
        $sql = "SELECT machine_desc, machine_model, cpu, number_processors FROM `machine` WHERE serial_number = :serial_number";
        $machine_data = $queryobj->query($sql, [':serial_number' => $this->serial_number]);
        $machine_desc = $machine_data[0]->machine_desc ?? '';
        $machine_cpu = $machine_data[0]->cpu ?? '';
        $machine_cpu_raw = $machine_cpu; // Preserve human-readable CPU name for description
        $machine_model = $machine_data[0]->machine_model ?? '';
        $machine_cores = $machine_data[0]->number_processors ?? 0;
        
        // Exclude virtual machines by checking for specific substrings.
        $desc_lower = strtolower($machine_desc);
        $model_lower = strtolower($machine_model);
        if (strpos($desc_lower, 'virtual machine') !== false
            || strpos($model_lower, 'vmware') !== false
            || strpos($model_lower, 'parallels') !== false
            || strpos($model_lower, 'virtualbox') !== false
            || strpos($model_lower, 'qemu') !== false) {
            // Do not terminate the entire request; return early instead.
            return false;
        }

        // =====================================================
        // GPU DATA RETRIEVAL
        // =====================================================
        // Query GPU table to obtain the number of GPU cores.
        $sql_gpu = "SELECT num_cores FROM `gpu` WHERE serial_number = ?";
        $gpu_data = $queryobj->query($sql_gpu, [$this->serial_number]);
        if (!empty($gpu_data)) {
            $machine_gpu_cores = $gpu_data[0]->num_cores;
        } else {
            $machine_gpu_cores = 0; // Default value when no GPU data is available.
        }

        $decoded = geekbench_get_decoded_benchmarks();
        $benchmarks = $decoded['mac'];
        $gpu_opencl_benchmarks = $decoded['opencl'];
        $gpu_metal_benchmarks = $decoded['metal'];

        // =====================================================
        // MACHINE CPU STRING PREPARATION
        // =====================================================
        // Clean up the CPU string from unnecessary characters and text.
        if ($machine_cpu) {
            $machine_cpu = preg_replace("/[^A-Za-z0-9]/", '', explode("@", str_replace(array('(R)', 'CPU ', '(TM)2', '(TM)', 'Core2'), array('', '', ' 2', '', 'Core 2'), $machine_cpu))[0]);
        }

        // Special handling for older MacBook models.
        if ($machine_desc && strpos($machine_desc, 'MacBook (13-inch, ') !== false) {
            $machine_desc = str_replace(array('13-inch, '), array(''), $machine_desc);
        }

        // =====================================================
        // MACHINE DESCRIPTION PARSING FOR MATCHING
        // =====================================================
        // Split the machine description into components: base name, screen size, and year.
        $desc_array = explode("(", $machine_desc ?: '');
        if (count($desc_array) > 1) {
            // Clean the base model name.
            $machine_name = preg_replace("/[^A-Za-z]/", '', str_replace(array('Server'), array(''), $desc_array[0]));
            // Extract screen size if available.
            if ($machine_desc && strpos($machine_desc, '-inch') !== false) {
                $machine_inch = preg_replace("/[^0-9]/", '', explode("-inch", str_replace(array('5K'), array(''), $desc_array[1]))[0]);
            } else {
                $machine_inch = "";
            }
            // Extract year from the description if present.
            if ($machine_desc && strpos($machine_desc, ' 20') !== false) {
                $machine_year = "20" . preg_replace("/[^0-9]/", '', explode(", ", explode(" 20", str_replace(array('5K'), array(''), $desc_array[1]))[1])[0]);
            } else {
                $machine_year = "";
            }
        } else {
            // Fix for other machines without a year in their name
            $machine_name = preg_replace("/[^A-Za-z]/", '', str_replace(array('Server'), array(''), $desc_array[0]));
            $machine_inch = "";
            $machine_year = "";
        }

        // Concatenate the machine name and screen size to form the matching identifier.
        $machine_match = ($machine_name . $machine_inch);

        $did_match = false;
        $got_opencl_score = false;
        $got_metal_score = false;

        // =====================================================
        // LOOP THROUGH EACH BENCHMARK TO FIND A MATCH
        // =====================================================
        $exact_match_found = false;
        $fallback_candidate = null;
        $fallback_candidate_has_mac_gpu = false;
        $cpu_only_candidate = null;
        $gpu_only_candidate = null;
        $gpu_only_candidate_has_mac_gpu = false;
        $gpu_only_candidate_cpu_exact = false;
        $gpu_only_candidate_gen_distance = 9999;

        if (is_object($benchmarks) && isset($benchmarks->devices) && is_array($benchmarks->devices)) {
        foreach ($benchmarks->devices as $benchmark) {

            // -------------------------
            // Prepare Benchmark Name for Matching
            // -------------------------
            $name_array = explode("(", $benchmark->name);
            if (count($name_array) > 1) {
                // Extract the base benchmark model name.
                $benchmark_desc = preg_replace("/[^A-Za-z]/", '', str_replace(array('Server'), array(''), $name_array[0]));

                // =====================================================
                // NAME MAPPING TO NORMALIZE MODEL NAMES (ESSENTIAL)
                // =====================================================
                $nameMapping = [
                    'iMac (27-inch Retina)' => 'iMac (Retina 27-inch Late 2014)',
                    'MacBook Pro (15-inch Mid 2012)' => 'MacBook Pro (15-inch, Mid 2012)',
                    'iMac (21.5-inch Retina Early 2019)' => 'iMac (Retina 4K, 21.5-inch, 2019)',
                    'MacBook Air (Mid 2017)' => 'MacBook Air (13-inch 2017)',
                    'iMac (21.5-inch Retina Mid 2017)' => 'iMac (Retina 4K, 21.5-inch, 2017)',
                    'MacBook Air (Early 2020)' => 'MacBook Air (Retina, 13-inch, 2020)',
                    'MacBook Pro (15-inch Mid 2019)' => 'MacBook Pro (15-inch 2019)',
                    'MacBook (Mid 2017)' => 'MacBook (Retina 12-inch 2017)',
                    'MacBook Air (Late 2018)' => 'MacBook Air (Retina 13-inch 2018)',
                    'iMac Pro (Late 2017)' => 'iMac Pro (2017)',
                    'MacBook Air (Late 2020)' => 'MacBook Air (M1, 2020)',
                    'MacBook Air (11-inch Mid 2013)' => 'MacBook Air (11-inch Early 2014)',
                ];

                // If the benchmark name exists in the mapping, update it accordingly.
                if (isset($nameMapping[$benchmark->name])) {
                    $benchmark->name = $nameMapping[$benchmark->name];
                }

                // Special case handling for a specific 2013 MacBook Air.
                if ($benchmark->name == 'MacBook Air (11-inch Mid 2013)' && strpos($benchmark->description, '4650U') !== false) {
                    $benchmark->name = 'MacBook Air (11-inch Early 2014)';
                }

                // Specific adjustment for an iMac description error.
                if ($benchmark->name == 'iMac (21.5-inch Late 2012)' && strpos($benchmark->description, '3335S') !== false) {
                    $benchmark->description = str_replace('3335S', '3330S', $benchmark->description);
                }

                // Re-split the benchmark name after any mapping adjustments.
                $name_array = explode("(", $benchmark->name);

                // =====================================================
                // Extract Benchmark Screen Size and Year
                // =====================================================
                if (strpos($benchmark->name, '-inch') !== false) {
                    $benchmark_inch = preg_replace("/[^0-9]/", '', explode("-inch", $name_array[1])[0]);
                } else {
                    $benchmark_inch = "";
                }

                // Check if benchmark name contains year
                if (strpos($benchmark->name, ' 20') !== false) {
                    $benchmark_year = "20" . preg_replace("/[^0-9]/", '', explode(", ", explode(" 20", $name_array[1])[1])[0]);
                } else {
                    $benchmark_year = "";
                }
            } else {
                // Fix machines without a year in their name
                $benchmark_desc = preg_replace("/[^A-Za-z]/", '', str_replace(array('Server'), array(''), $name_array[0]));
                $benchmark_inch = "";
                $benchmark_year = "";
            }

            // Special fix for a known JSON error with a specific benchmark description.
            if ($benchmark->description === "Apple M1 Pro @ 3.2 GHz (10 CPU cores, 10 GPU cores)") {
                $benchmark->description = "Apple M1 Pro @ 3.2 GHz (10 CPU cores, 16 GPU cores)";
            }

            // Construct the benchmark matching identifier from the cleaned description and screen size.
            $benchmark_match = ($benchmark_desc . $benchmark_inch);

            // -------------------------
            // Process Benchmark CPU and Core Details
            // -------------------------
            $benchmark_cpu = preg_replace("/[^A-Za-z0-9]/", '', explode("@", $benchmark->description)[0]);
            // Prefer explicit CPU core count from description, e.g. "(10 CPU cores, 16 GPU cores)"
            $benchmark_cores = null;
            if (preg_match('/\((\d+)\s*CPU cores/i', $benchmark->description, $coreMatches)) {
                $benchmark_cores = (string) ((int) $coreMatches[1]);
            }
            // Fallback to legacy extraction if regex fails (keeps backward compatibility)
            if ($benchmark_cores === null || $benchmark_cores === '') {
                $benchmark_cores = preg_replace("/[^0-9]/", '', explode("GHz", $benchmark->description)[1] ?? '');
            }

            $benchmark_gpu_cores_pattern = '/(\d+)\s+GPU cores/';
            if (preg_match($benchmark_gpu_cores_pattern, $benchmark->description, $matches)) {
                $benchmark_gpu_cores = intval($matches[1]);
            } else {
                $benchmark_gpu_cores = 0;
            }

            // If legacy extraction produced long strings, coerce to int to drop trailing digits
            $benchmark_cores = (string) ((int) $benchmark_cores);

            // Optional explicit core counts (e.g. placeholder JSON) — disambiguate same name, different GPU
            if (isset($benchmark->cpu_cores) && $benchmark->cpu_cores !== null && $benchmark->cpu_cores !== '') {
                $benchmark_cores = (string) ((int) $benchmark->cpu_cores);
            }
            if (isset($benchmark->gpu_cores) && $benchmark->gpu_cores !== null && $benchmark->gpu_cores !== '') {
                $benchmark_gpu_cores = (int) $benchmark->gpu_cores;
            }

            // Missing GPU in API description: infer from inventory (not for placeholders — those must match a variant)
            if ($benchmark_gpu_cores === 0 && empty($benchmark->placeholder)) {
                $benchmark_gpu_cores = $machine_gpu_cores;
            }

            // -------------------------
            // PRIMARY MATCHING: Exact Match Check
            // -------------------------
            if ($benchmark_match == $machine_match && $benchmark_cpu == $machine_cpu && $benchmark_cores == $machine_cores && $benchmark_gpu_cores == $machine_gpu_cores) {
                $this->score = $benchmark->score;
                $this->multiscore = $benchmark->multicore_score;
                $this->model_name = $benchmark->name;
                if (!empty($benchmark->placeholder)) {
                    $this->model_name .= '*';
                }
                $this->description = $benchmark->description;
                // Prefer this machine's CPU brand/model; keep Geekbench @ freq/cores
                if (!empty($machine_cpu_raw) && strpos($this->description, '@') !== false) {
                    $parts = explode('@', $this->description, 2);
                    $label = geekbench_clean_cpu_label($machine_cpu_raw);
                    $this->description = ($label !== '' ? $label : trim($machine_cpu_raw)) . ' @' . $parts[1];
                }
                $this->description = geekbench_clean_cpu_description($this->description);
                $this->samples = $benchmark->samples;
                
                // Store OpenCL and Metal scores from mac_benchmarks if they exist
                if (isset($benchmark->opencl) && !empty($benchmark->opencl)) {
                    $this->opencl_score = $benchmark->opencl;
                    $this->opencl_samples = $benchmark->samples;
                    $got_opencl_score = true;
                }
                if (isset($benchmark->metal) && !empty($benchmark->metal)) {
                    $this->metal_score = $benchmark->metal;
                    $this->metal_samples = $benchmark->samples;
                    $got_metal_score = true;
                }
                
                $exact_match_found = true;
                $did_match = true;
                break;
            }
            // -------------------------
            // SECONDARY MATCHING: Record Fallback Candidate (CPU+GPU)
            // Prefer candidates that already include Metal/OpenCL in Mac JSON
            // -------------------------
            else if ($benchmark_cpu == $machine_cpu &&
                     $benchmark_cores == $machine_cores &&
                     $benchmark_gpu_cores == $machine_gpu_cores) {
                $has_mac_gpu = (isset($benchmark->metal) && !empty($benchmark->metal)) || (isset($benchmark->opencl) && !empty($benchmark->opencl));
                if ($fallback_candidate === null) {
                    $fallback_candidate = $benchmark;
                    $fallback_candidate_has_mac_gpu = $has_mac_gpu;
                } else {
                    // Replace with a candidate that has GPU metrics if current one doesn't
                    if ($has_mac_gpu && !$fallback_candidate_has_mac_gpu) {
                        $fallback_candidate = $benchmark;
                        $fallback_candidate_has_mac_gpu = true;
                    } elseif ($has_mac_gpu && $fallback_candidate_has_mac_gpu) {
                        // If both have GPU metrics, prefer the one with more samples if available
                        $current_samples = $benchmark->samples ?? 0;
                        $saved_samples = $fallback_candidate->samples ?? 0;
                        if ($current_samples > $saved_samples) {
                            $fallback_candidate = $benchmark;
                            $fallback_candidate_has_mac_gpu = true;
                        }
                    }
                }
            }
            // -------------------------
            // TERTIARY MATCHING: Record CPU-only and GPU-only candidates
            // -------------------------
            else {
                // Same chip + CPU core count can exist with different GPU counts — require GPU match when known
                $gpu_ok_for_cpu_only = ((int) $machine_gpu_cores === 0)
                    || ((int) $benchmark_gpu_cores === (int) $machine_gpu_cores);
                if ($benchmark_cpu == $machine_cpu && $benchmark_cores == $machine_cores && $gpu_ok_for_cpu_only && $cpu_only_candidate === null) {
                    $cpu_only_candidate = $benchmark;
                }
                if ($benchmark_gpu_cores == $machine_gpu_cores && $benchmark_cpu == $machine_cpu) {
                    $has_mac_gpu = (isset($benchmark->metal) && !empty($benchmark->metal)) || (isset($benchmark->opencl) && !empty($benchmark->opencl));
                    // Determine CPU generation proximity (Apple M-series)
                    $cpu_exact_match = ($benchmark_cpu == $machine_cpu);
                    $gen_distance = 9999;
                    if (preg_match('/AppleM(\d+)/i', $benchmark_cpu, $m1) && preg_match('/AppleM(\d+)/i', $machine_cpu, $m2)) {
                        $gen_distance = abs(((int)$m1[1]) - ((int)$m2[1]));
                    }
                    if ($gpu_only_candidate === null) {
                        $gpu_only_candidate = $benchmark;
                        $gpu_only_candidate_has_mac_gpu = $has_mac_gpu;
                        $gpu_only_candidate_cpu_exact = $cpu_exact_match;
                        $gpu_only_candidate_gen_distance = $gen_distance;
                    } else {
                        // Prefer exact CPU generation match first
                        if ($cpu_exact_match && !$gpu_only_candidate_cpu_exact) {
                            $gpu_only_candidate = $benchmark;
                            $gpu_only_candidate_has_mac_gpu = $has_mac_gpu;
                            $gpu_only_candidate_cpu_exact = true;
                            $gpu_only_candidate_gen_distance = $gen_distance;
                        }
                        // If neither is exact, prefer closer CPU generation (e.g., M4 over M1)
                        elseif (!$gpu_only_candidate_cpu_exact && $gen_distance < $gpu_only_candidate_gen_distance) {
                            $gpu_only_candidate = $benchmark;
                            $gpu_only_candidate_has_mac_gpu = $has_mac_gpu;
                            $gpu_only_candidate_cpu_exact = false;
                            $gpu_only_candidate_gen_distance = $gen_distance;
                        }
                        // If gen distance ties, prefer candidates that have Mac JSON GPU metrics
                        elseif ($gen_distance == $gpu_only_candidate_gen_distance && $has_mac_gpu && !$gpu_only_candidate_has_mac_gpu) {
                            $gpu_only_candidate = $benchmark;
                            $gpu_only_candidate_has_mac_gpu = true;
                            $gpu_only_candidate_cpu_exact = false;
                            $gpu_only_candidate_gen_distance = $gen_distance;
                        }
                        // As final tiebreaker, prefer higher samples
                        elseif ($gen_distance == $gpu_only_candidate_gen_distance && $has_mac_gpu == $gpu_only_candidate_has_mac_gpu) {
                            $current_samples = $benchmark->samples ?? 0;
                            $saved_samples = $gpu_only_candidate->samples ?? 0;
                            if ($current_samples > $saved_samples) {
                                $gpu_only_candidate = $benchmark;
                                $gpu_only_candidate_has_mac_gpu = $has_mac_gpu;
                                $gpu_only_candidate_cpu_exact = $cpu_exact_match;
                                $gpu_only_candidate_gen_distance = $gen_distance;
                            }
                        }
                    }
                }
            }
        }
        }

        // Only use fallback if no exact match was found after checking all entries
        if (!$exact_match_found && !is_null($fallback_candidate)) {
            $this->score = $fallback_candidate->score;
            $this->multiscore = $fallback_candidate->multicore_score;
            $this->model_name = $fallback_candidate->name . "*";  // Mark fallback with an asterisk
            $this->description = $fallback_candidate->description;
            if (!empty($machine_cpu_raw) && strpos($this->description, '@') !== false) {
                $parts = explode('@', $this->description, 2);
                $label = geekbench_clean_cpu_label($machine_cpu_raw);
                $this->description = ($label !== '' ? $label : trim($machine_cpu_raw)) . ' @' . $parts[1];
            }
            $this->description = geekbench_clean_cpu_description($this->description);
            $this->samples = $fallback_candidate->samples;
            if (isset($fallback_candidate->metal)) {
                $this->metal_score = $fallback_candidate->metal;
                $this->metal_samples = $fallback_candidate->samples ?? null;
                $got_metal_score = true;
            }
            if (isset($fallback_candidate->opencl)) {
                $this->opencl_score = $fallback_candidate->opencl;
                $this->opencl_samples = $fallback_candidate->samples ?? null;
                $got_opencl_score = true;
            }
            $did_match = true;
        }
        // Fallback-to-fallback: merge CPU from CPU-only candidate and GPU from GPU-only (or let GPU JSON fill)
        else if (!$exact_match_found && is_null($fallback_candidate) && ($cpu_only_candidate !== null || $gpu_only_candidate !== null)) {
            if ($cpu_only_candidate !== null) {
                $this->score = $cpu_only_candidate->score ?? null;
                $this->multiscore = $cpu_only_candidate->multicore_score ?? null;
                $this->model_name = 'N/A*';
                $this->description = $cpu_only_candidate->description ?? null;
                if (!empty($machine_cpu_raw)) {
                    $label = geekbench_clean_cpu_label($machine_cpu_raw);
                    if ($label === '') {
                        $label = trim($machine_cpu_raw);
                    }
                    if (!empty($this->description) && strpos($this->description, '@') !== false) {
                        $parts = explode('@', $this->description, 2);
                        $this->description = 'Estimated ' . $label . ' @' . $parts[1];
                    } else {
                        // Ensure the description is clearly marked as estimated even if '@' is missing
                        if (empty($this->description)) {
                            $this->description = 'Estimated ' . $label;
                        } elseif (stripos($this->description, 'Estimated ') !== 0) {
                            $this->description = 'Estimated ' . $this->description;
                        }
                    }
                    // Ensure the core counts in the parenthetical reflect the merged CPU and GPU cores
                    if (strpos($this->description, '(') !== false) {
                        // Replace CPU cores count
                        $this->description = preg_replace('/\(\s*\d+\s*CPU cores/i', '(' . (int) $machine_cores . ' CPU cores', $this->description);
                        // Replace GPU cores count after "CPU cores,"
                        $this->description = preg_replace('/(CPU cores,\s*)\d+\s*GPU cores\)/i', '$1' . (int) $machine_gpu_cores . ' GPU cores)', $this->description);
                    } else {
                        // Append counts if missing
                        $this->description .= ' (' . (int) $machine_cores . ' CPU cores, ' . (int) $machine_gpu_cores . ' GPU cores)';
                    }
                }
                $this->samples = $cpu_only_candidate->samples ?? null;
            }

            // Prefer GPU fields from a GPU-only candidate if present (from Mac JSON), else GPU JSON matching will populate later
            if ($gpu_only_candidate !== null) {
                if (!$got_metal_score && isset($gpu_only_candidate->metal)) {
                    $this->metal_score = $gpu_only_candidate->metal;
                    $this->metal_samples = $gpu_only_candidate->samples ?? null;
                    $got_metal_score = true;
                }
                if (!$got_opencl_score && isset($gpu_only_candidate->opencl)) {
                    $this->opencl_score = $gpu_only_candidate->opencl;
                    $this->opencl_samples = $gpu_only_candidate->samples ?? null;
                    $got_opencl_score = true;
                }
            }

            $did_match = true;
        }

        // Normalize CPU description for display (strip (R)/(TM), drop duplicate @ freq)
        if (!empty($this->description)) {
            $this->description = geekbench_clean_cpu_description($this->description);
        }

        // =====================================================
        // RECORD TIMING AND GPU MODEL HANDLING
        // =====================================================
        // Set the last_run timestamp to the current time.
        $this->last_run = time();
        
        // Persist detected GPU core count for visibility and future comparisons
        if (isset($machine_gpu_cores)) {
            $this->gpu_cores = (int) $machine_gpu_cores;
        }

        $gpu_model = "";

        // If no new data is provided, determine the GPU model from previous data or another module.
        if ($data == "" && !is_null($this->rs["gpu_name"])) {
            $gpu_model = $this->rs["gpu_name"];
        } else if ($data == "" && is_null($this->rs["gpu_name"])) {
            // If no GPU name is present, create a new Gpu_model to retrieve it.
            $gpu = new Gpu_model($this->serial_number);
            $gpu_model = $gpu->rs["model"];
        }

        // If new data is provided or a GPU model is available, process GPU benchmark data.
        if ($data !== "" || $gpu_model !== "") {
            // If we have data, use that
            if ($data != "") {
                // Process the incoming plist data.
                $parser = new CFPropertyList();
                $parser->parse($data);
                $plist = $parser->toArray();

                // Update GPU model and last_run timestamp from the plist if present.
                $gpu_model = isset($plist['model']) ? $plist['model'] : '';
                if (isset($plist['last_run'])) {
                    $this->last_run = (int) $plist['last_run'];
                }
            }

            // Standardize the GPU model name by removing vendor-specific prefixes.
            $this->gpu_name = str_replace(array('AMD ', 'NVIDIA ', 'Intel ', 'HD Graphics 3000', 'ATI '), array('', '', '', 'HD Graphics', ''), $gpu_model);

            // Loop through all GPU CUDA benchmarks until match is found
            // foreach ($gpu_cuda_benchmarks->devices as $gpu_cuda_benchmark) {

            //     // Check through for a matching GPU
            //     if ($gpu_cuda_benchmark->name == $this->gpu_name) {

            //         // Fill in data from matching entry
            //         $this->cuda_samples = $gpu_cuda_benchmark->samples;
            //         $this->cuda_score = $gpu_cuda_benchmark->score;

            //         // Exit loop because we found a match
            //         break;
            //     }
            // }

            // =====================================================
            // GPU OPENCL BENCHMARK MATCHING
            // =====================================================
            if (!$got_opencl_score && is_object($gpu_opencl_benchmarks) && isset($gpu_opencl_benchmarks->devices) && is_array($gpu_opencl_benchmarks->devices)) {
                foreach ($gpu_opencl_benchmarks->devices as $gpu_opencl_benchmark) {
                    // Prepare the GPU name by removing extraneous text.
                    $gpu_opencl_benchmark_prepared = str_replace(array('NVIDIA ', '(R)', '(TM)', 'Intel ', 'AMD ', 'Radeon HD - ', ' Compute Engine', 'ATI '), array('', '', '', '', '', '', '', ''), $gpu_opencl_benchmark->name);

                    // If a match is found, store the OpenCL benchmark values.
                    if ($gpu_opencl_benchmark_prepared == $this->gpu_name) {
                        // Don't set OpenCL scores for older AMD GPUs as they'll use Metal scores instead
                        if (strpos($gpu_model, 'AMD') === false || strpos($gpu_model, 'RX') !== false || strpos($gpu_model, 'Vega') !== false) {
                            $this->opencl_samples = $gpu_opencl_benchmark->samples;
                            $this->opencl_score = $gpu_opencl_benchmark->score;
                        }
                        break;
                    }
                }
            }

            // =====================================================
            // GPU METAL BENCHMARK MATCHING
            // =====================================================
            if (!$got_metal_score && is_object($gpu_metal_benchmarks) && isset($gpu_metal_benchmarks->devices) && is_array($gpu_metal_benchmarks->devices)) {
                foreach ($gpu_metal_benchmarks->devices as $gpu_metal_benchmark) {
                    // Prepare the GPU model name for matching.
                    $gpu_metal_benchmark_prepared = str_replace(array('NVIDIA ', '(R)', '(TM)', 'Intel ', 'AMD ', 'Radeon HD - '), array('', '', '', '', '', ''), $gpu_metal_benchmark->name);

                    if ($gpu_metal_benchmark_prepared == 'Iris Graphics 6000') {
                        $gpu_metal_benchmark_prepared = 'HD Graphics 6000';
                    }

                    if ($gpu_metal_benchmark_prepared == 'Iris Graphics') {
                        $gpu_metal_benchmark_prepared = 'Iris';
                    }

                    if ($gpu_metal_benchmark_prepared == 'Iris Pro Graphics') {
                        $gpu_metal_benchmark_prepared = 'Iris Pro';
                    }

                    // If the prepared GPU model matches, store the Metal benchmark values.
                    if ($gpu_metal_benchmark_prepared == $this->gpu_name) {
                        $this->metal_samples = $gpu_metal_benchmark->samples;
                        $this->metal_score = $gpu_metal_benchmark->score;
                        
                        // For older AMD GPUs, use Metal scores for OpenCL as well
                        if (strpos($gpu_model, 'AMD') !== false && strpos($gpu_model, 'RX') === false && strpos($gpu_model, 'Vega') === false) {
                            $this->opencl_samples = $gpu_metal_benchmark->samples;
                            $this->opencl_score = $gpu_metal_benchmark->score;
                        }
                        
                        break;
                    }
                }
            }
        }

        // =====================================================
        // GEEKBENCH AI — Neural Engine Quantized (chip-level)
        // =====================================================
        $this->ai_score = null;
        $this->ai_samples = null;
        $ai = geekbench_ai_lookup_for_cpu($machine_cpu_raw);
        if ($ai['score'] !== null) {
            $this->ai_score = $ai['score'];
            $this->ai_samples = $ai['samples'];
        }

        // =====================================================
        // SAVE MATCHED DATA
        // =====================================================
        // If a benchmark match was found (exact or fallback), save the record.
        if ($did_match) {
            $this->save();
        }
    }
}
