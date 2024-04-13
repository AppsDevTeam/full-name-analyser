<?php

require __DIR__ . '/vendor/autoload.php';

$analyser = new \ADT\FullNameAnalyser\FullNameAnalyser('cs', 'CZ', 1);
var_dump($analyser->analyse('Andrea Andrejka'));