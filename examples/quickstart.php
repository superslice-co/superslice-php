<?php

// SUPERSLICE_API_KEY=sk_... php examples/quickstart.php path/to/model.stl
require __DIR__ . '/../vendor/autoload.php';

$client = new Superslice\Client();

$slice = $client->slices->create([
    'file' => $argv[1] ?? 'tests/cube.stl',
    'slicer' => 'bambu-studio',
    'printer' => 'Bambu Lab A1 0.4 nozzle',
    'process' => '0.20mm Standard @BBL A1',
    'filament' => 'Bambu PLA Basic @BBL A1',
    'plate_type' => 'Textured PEI Plate',
]);

$slice = $client->slices->wait($slice['id']);
if ($slice['status'] === 'failed') {
    exit("failed: {$slice['error']['code']}\n");
}
echo "{$slice['result']['print_time_s']} s, {$slice['result']['filament_g']} g\n";
