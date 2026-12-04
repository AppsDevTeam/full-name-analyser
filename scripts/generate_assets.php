<?php

// https://archiv.mv.gov.cz/clanek/seznam-jmen.aspx
const MV_NAMES_URL = 'https://archiv.mv.gov.cz/soubor/opendata-seznam-jmen-csv.aspx';
// https://github.com/KarlAmort/firstname-database (GNU FDL 1.2)
const FIRST_NAME_DATABASE_URL = 'https://raw.githubusercontent.com/KarlAmort/firstname-database/bb040db50fec19558e853062c49e0029e1805a90/firstnames.csv';

const LOCAL_COLUMNS = ['Czech Republic', 'Slovakia'];

// GNU FDL vyžaduje u upravené verze zachovat copyrighty, uvést změny a odkázat na licenci
const ASSET_HEADER = <<<'TXT'
/**
 * Databáze křestních jmen vygenerovaná skriptem scripts/generate_assets.php z:
 *
 * - seznamu jmen Ministerstva vnitra ČR (otevřená data)
 *   https://archiv.mv.gov.cz/clanek/seznam-jmen.aspx
 *
 * - firstname-database (upraveno: převedeno na převažující pohlaví jména v Česku a na Slovensku,
 *   případně ve všech zemích, a sloučeno se seznamem MV)
 *   https://github.com/KarlAmort/firstname-database
 *   Copyright (c) 2007-2008 Jörg MICHAEL, Adalbert-Stifter-Str. 11, 30655 Hannover, Germany
 *   Copyright (c) 2016 Matthias Winkelmann, https://github.com/MatthiasWinkelmann/name-database
 *   Copyright (c) Apps Dev Team, https://www.appsdevteam.com (úpravy)
 *
 * Permission is granted to copy, distribute and/or modify this document under the terms of the GNU Free
 * Documentation License, Version 1.2 or any later version published by the Free Software Foundation;
 * with no Invariant Sections, no Front-Cover Texts, and no Back-Cover Texts. A copy of the license
 * is included in the file LICENSE-GFDL.txt.
 */
TXT;

$transliterator = Transliterator::create('Any-Latin; Latin-ASCII');

$names = [];

$add = function (string $name, ?string $mvGender, array $weights) use (&$names, $transliterator) {
	$name = mb_strtolower($name);
	if (mb_strlen($name) < 2) {
		return;
	}

	foreach ([$name, $transliterator->transliterate($name)] as $index => $key) {
		$entry = $names[$index][$key] ?? ['mv' => [], 'weights' => []];
		if ($mvGender) {
			$entry['mv'][$mvGender] = true;
		}
		foreach ($weights as $column => $genderWeights) {
			foreach ($genderWeights as $gender => $weight) {
				$entry['weights'][$column][$gender] = ($entry['weights'][$column][$gender] ?? 0) + $weight;
			}
		}
		$names[$index][$key] = $entry;
	}
};

$handle = fopen(MV_NAMES_URL, 'r');
fgetcsv($handle, 0, ',', '"', '');
while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
	// "JAN **" - hvězdičky jsou poznámky pod čarou v xlsx verzi seznamu
	$name = trim(str_replace('*', '', $row[1]));
	// v seznamu je i překlep "NEUTRÁLNI"
	$type = $transliterator->transliterate($row[0]);

	$gender = ['MUZ' => 'm', 'ZENA' => 'f'][$type] ?? 'n';

	$add($name, $gender, []);
}
fclose($handle);

$handle = fopen(FIRST_NAME_DATABASE_URL, 'r');
$header = fgetcsv($handle, 0, ';', '"', '');
while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
	// "Abdel+Aziz" je víceslovné jméno, analyser jména dělí podle mezer
	if (strpos($row[0], '+') !== false) {
		continue;
	}

	// "?" je unisex bez převahy, "1M"/"1F" záleží na pozici ve víceslovném jméně
	$gender = ['M' => 'm', '?M' => 'm', '1M' => 'm', 'F' => 'f', '?F' => 'f', '1F' => 'f'][$row[1]] ?? null;

	$weights = [];
	if ($gender) {
		foreach (array_slice($header, 2, null, true) as $column => $country) {
			if ($row[$column] !== '') {
				// četnost je zakódovaná jako 2^x % populace
				$weight = 2 ** (int) $row[$column];
				if (in_array($country, LOCAL_COLUMNS, true)) {
					$weights['local'][$gender] = ($weights['local'][$gender] ?? 0) + $weight;
				}
				$weights['all'][$gender] = ($weights['all'][$gender] ?? 0) + $weight;
			}
		}
	}

	$add($row[0], null, $weights);
}
fclose($handle);

$getTendency = function (array $weights): string {
	foreach (['local', 'all'] as $column) {
		$male = $weights[$column]['m'] ?? 0;
		$female = $weights[$column]['f'] ?? 0;
		if ($male !== $female) {
			return $male > $female ? 'm' : 'f';
		}
	}

	return '';
};

// "m"/"f" - jednoznačně mužské/ženské jméno podle MV
// "n", "nm", "nf" - rodově neutrální jméno nebo jméno mimo seznam MV, případně s převažujícím pohlavím
foreach (['first_name.php', 'first_name_ascii.php'] as $index => $file) {
	$output = [];
	foreach ($names[$index] as $name => $entry) {
		if (count($entry['mv']) === 1 && !isset($entry['mv']['n'])) {
			$output[$name] = array_key_first($entry['mv']);
		} else {
			$output[$name] = 'n' . $getTendency($entry['weights']);
		}
	}
	ksort($output, SORT_STRING);

	file_put_contents(__DIR__ . '/../src/assets/' . $file, "<?php\n\n" . ASSET_HEADER . "\n\nreturn " . var_export($output, true) . ";\n");
}
