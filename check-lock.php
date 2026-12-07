<?php
$lock = json_decode(file_get_contents(__DIR__ . '/composer.lock'), true);

echo "LOCK PLATFORM REQUIREMENTS:\n";
print_r($lock['platform'] ?? []);

echo "\nPACKAGE PHP REQUIREMENTS:\n";

foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
    if (isset($package['require']['php'])) {
        echo $package['name'] . " : " . $package['require']['php'] . PHP_EOL;
    }
}
