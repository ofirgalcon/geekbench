<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Geekbench_model::class, function (Faker\Generator $faker) {
    try {
        list($modelcode, $machine_name, $machine_model, $machine_desc, $cpu, $cores, $memory) =
            FakerDataStore::get('geekbench_factory', 'machine');
    } catch (\Throwable $th) {
        $cpu = 'Apple M2';
        $machine_desc = 'MacBook Air (15-inch, M2, 2023)';
        $cores = 8;
        $memory = 16;
    }

    // Rough Geekbench 7 single/multi from real clients
    $scores = [
        'Apple M1' => [2300, 8200, 33000, 8],
        'Apple M1 Pro' => [2325, 8193, 33104, 8],
        'Apple M2' => [2590, 9700, 44000, 10],
        'Apple M2 Pro' => [2800, 11000, 48000, 16],
        'Apple M2 Max' => [2900, 14500, 70000, 30],
        'Apple M3' => [3000, 11000, 50000, 10],
        'Apple M3 Pro' => [3200, 13000, 55000, 14],
        'Apple M4' => [3720, 14680, 54800, 10],
        'Apple M4 Pro' => [3900, 16000, 65000, 16],
    ];
    $chip = $scores[$cpu] ?? [2600, 9700, 45000, max(8, $cores)];
    $single = $chip[0] + $faker->numberBetween(-40, 40);
    $multi = $chip[1] + $faker->numberBetween(-100, 100);
    $metal = $chip[2] + $faker->numberBetween(-500, 500);
    $gpuCores = $chip[3];
    $gpuName = preg_replace('/\s+(Pro|Max|Ultra)$/', '', $cpu);

    return [
        'score' => $single,
        'multiscore' => $multi,
        'model_name' => $machine_desc,
        'description' => $cpu . ', ' . ($memory ?? 16) . ' GB',
        'samples' => $faker->numberBetween(10, 500),
        'cuda_score' => null,
        'cuda_samples' => null,
        'opencl_score' => null,
        'opencl_samples' => null,
        'metal_score' => $metal,
        'metal_samples' => $faker->numberBetween(10, 500),
        'ai_score' => strpos($cpu, 'Apple M') === 0
            ? (30000 + $faker->numberBetween(0, 50000))
            : null,
        'ai_samples' => strpos($cpu, 'Apple M') === 0
            ? $faker->numberBetween(10, 60)
            : null,
        'gpu_name' => $gpuName,
        'last_run' => $faker->dateTimeBetween('-90 days')->format('U'),
        'gpu_cores' => $gpuCores,
    ];
});
