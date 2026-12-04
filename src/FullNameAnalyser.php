<?php

declare(strict_types=1);

namespace ADT\FullNameAnalyser;

use ADT\FullNameAnalyser\Exception\InvalidFullNameException;
use ADT\Utils\Strings;
use Exception;
use Granam\CzechVocative\CzechName;
use Transliterator;

final class FullNameAnalyser
{
	const GENDER_MALE = 'male';
	const GENDER_FEMALE = 'female';

	const VOCATIVE_FORM_INFORMAL = 0;
	const VOCATIVE_FORM_FORMAL = 1;

	const TITLES_AFTER_WITHOUT_DOT = ['MBA', 'BBA', 'DBA', 'MPA', 'MPH', 'MSc', 'BSc', 'MA', 'BA', 'LLM', 'LLB', 'PhD'];

	const LEGAL_FORM_PATTERN = '/(^|[\s,])(s\.\s?r\.\s?o\.|spol\.|a\.\s?s\.|k\.\s?s\.|v\.\s?o\.\s?s\.|z\.\s?s\.|z\.\s?ú\.|o\.\s?p\.\s?s\.|s\.\s?p\.|družstvo|ltd\.?|gmbh|inc\.?)($|[\s,])/iu';

	const DB = __DIR__ . '/assets/first_name.php';
	const DB_ASCII = __DIR__ . '/assets/first_name_ascii.php';

	private static Transliterator $transliterator;
	private static array $dbs = [];

	private string $language;
	private int $vocativeForm;

	/**
	 * @throws Exception
	 */
	public function __construct(string $language, string $country, int $vocativeForm)
	{
		if (!in_array($language, ['cs', 'sk'])) {
			throw new Exception('Unsupported language.');
		}

		if (!in_array($country, ['CZ', 'SK'])) {
			throw new Exception('Unsupported country.');
		}

		if (!in_array($vocativeForm, [self::VOCATIVE_FORM_INFORMAL, self::VOCATIVE_FORM_FORMAL])) {
			throw new Exception('Unsupported form.');
		}

		$this->language = $language;
		$this->vocativeForm = $vocativeForm;

		self::$transliterator = Transliterator::create('Any-Latin; Latin-ASCII');
	}

	/**
	 * @throws InvalidFullNameException
	 * @throws Exception
	 */
	public function analyse(string $fullName, ?string $gender = null): ?Result
	{
		// před validací, která odmítá jednopísmenná slova ("spol. s r.o.", "a. s.")
		if (preg_match(self::LEGAL_FORM_PATTERN, $fullName)) {
			return null;
		}

		if (!Strings::validateFullName($fullName)) {
			throw new InvalidFullNameException('Parameter "$fullName" does not seem to be a valid full name.');
		}

		// if only lower letters are used, upper case first letter in each word
		if (mb_strtolower($fullName) === $fullName) {
			$fullName = mb_convert_case($fullName, MB_CASE_TITLE);
		}

		return $this->doAnalyse($fullName, $gender, $fullName !== self::$transliterator->transliterate($fullName));
	}

	/**
	 * @throws Exception
	 */
	private function doAnalyse(string $fullName, ?string $gender, bool $strict): ?Result
	{
		$parts = explode(',', $fullName, 2);
		$titleAfterComma = trim($parts[1] ?? '');
		$parts = preg_split('/\s+/', trim($parts[0]), -1, PREG_SPLIT_NO_EMPTY);

		$titlesBefore = [];
		$firstNames = [];
		$lastNames = [];
		while ($parts && strpos($parts[0], '.') !== false) {
			$titlesBefore[] = array_shift($parts);
		}

		// tituly za jménem bez čárky ("Jan Novák Ph.D.") a "ml."/"st."
		$titlesAfter = [];
		while (count($parts) > 1 && $this->isTitleAfter(end($parts))) {
			array_unshift($titlesAfter, array_pop($parts));
		}
		$titleAfter = implode(', ', array_filter([implode(' ', $titlesAfter), $titleAfterComma]));
		$titlesAfter = array_merge($titlesAfter, preg_split('/[\s,]+/', $titleAfterComma, -1, PREG_SPLIT_NO_EMPTY));

		// pokud je po odstraneni titulu jen jedno slovo, s nejvetsi pravdepodobnosti je to prijmeni
		if ($titlesBefore && count($parts) === 1) {
			$lastNames[] = $parts[0];

			if (!$gender) {
				$gender = $this->getGender(null, $parts[0], $strict);
			}
		} else {
			// nebyl zadan titul nebo zbyva vice nez jedno slovo
			foreach ($parts as $_part) {
				if (
					(
						$this->isFirstName($_part, $strict) // jedná se o křestní jméno
						||
						$firstNames && !$lastNames && $this->isInitial($_part) // iniciála prostředního jména ("Jan K. Novák")
					)
					&&
					(count($parts) !== 1 || $lastNames) // nezbývá poslední slovo nebo již bylo přiřazeno příjmení
				) {
					$firstNames[] = array_shift($parts);
				} else {
					$lastNames[] = array_shift($parts);
				}
			}

			if (!$firstNames) {
				return null;
			}

			if (!$gender) {
				$gender = $this->getGender($firstNames[0] ?? null, $lastNames[0], $strict);
			}
		}

		$vocative = [];

		if ($this->vocativeForm === self::VOCATIVE_FORM_FORMAL && $_vocativeByTitle = $this->getVocativeByTitle($titlesBefore, $titlesAfter, $gender)) {
			$vocative[] = $_vocativeByTitle;
		} else {
			if ($this->language === 'cs') {
				if ($this->vocativeForm === self::VOCATIVE_FORM_INFORMAL && $firstNames) {
					foreach ($firstNames as $_firstName) {
						$vocative[] = $this->isInitial($_firstName) ? $_firstName : $this->getVocative($_firstName, $gender, false);
					}
				} elseif ($this->vocativeForm === self::VOCATIVE_FORM_FORMAL)  {
					foreach ($lastNames as $_lastName) {
						$vocative[] = $this->getVocative($_lastName, $gender, true);
					}
				}
			} else {
				if ($this->vocativeForm === self::VOCATIVE_FORM_INFORMAL && $firstNames) {
					foreach ($firstNames as $_firstName) {
						$vocative[] = $_firstName;
					}
				} elseif ($this->vocativeForm === self::VOCATIVE_FORM_FORMAL) {
					foreach ($lastNames as $_lastName) {
						$vocative[] = $_lastName;
					}
				}
			}
		}

		return new Result(
			implode(' ', $titlesBefore),
			implode(' ', $firstNames),
			implode(' ', $lastNames),
			$titleAfter,
			$gender,
			implode(' ', $vocative)
		);
	}

	/**
	 * @throws Exception
	 */
	private function isFirstName(string $name, bool $strict): bool
	{
		return $this->getFromDb($name, $strict) !== null;
	}

	private function getGender(?string $firstName, string $lastName, bool $strict): string
	{
		$firstNameGender = $firstName ? $this->getFromDb($firstName, $strict) : null;

		// jednoznačně mužské/ženské jméno podle seznamu MV
		if ($firstNameGender === 'm') {
			return self::GENDER_MALE;
		} elseif ($firstNameGender === 'f') {
			return self::GENDER_FEMALE;
		}

		// končí-li příjmení na "á" nebo "ova", s největší pravděpodobností to bude žena
		$lastName = mb_strtolower($lastName);
		if (
			$this->endsWith($lastName, 'á')
			||
			$this->endsWith($lastName, 'ova')
		) {
			return self::GENDER_FEMALE;
		}

		// převažující pohlaví rodově neutrálního jména
		if ($firstNameGender === 'nf') {
			return self::GENDER_FEMALE;
		}

		return self::GENDER_MALE;
	}

	private function isInitial(string $word): bool
	{
		return (bool) preg_match('/^\p{Lu}\.$/u', $word);
	}

	private function isTitleAfter(string $word): bool
	{
		return strpos($word, '.') !== false || in_array($word, self::TITLES_AFTER_WITHOUT_DOT, true);
	}

	private function getVocativeByTitle(array $titlesBefore, array $titlesAfter, string $gender): ?string
	{
		$titles = array_map('mb_strtolower', array_merge($titlesBefore, $titlesAfter));

		if (in_array('prof.', $titles, true)) {
			return $this->language === 'cs'
				? ($gender === self::GENDER_MALE ? 'profesore' : 'profesorko')
				: ($gender === self::GENDER_MALE ? 'profesor' : 'profesorka');
		} elseif (in_array('doc.', $titles, true)) {
			return $this->language === 'cs'
				? ($gender === self::GENDER_MALE ? 'docente' : 'docentko')
				: ($gender === self::GENDER_MALE ? 'docent' : 'docentka');
		} elseif (array_intersect($titles, ['dr.', 'mudr.', 'mddr.', 'mvdr.', 'judr.', 'rndr.', 'pharmdr.', 'phdr.', 'thdr.', 'thlic.', 'ph.d.', 'phd', 'csc.', 'drsc.', 'th.d.', 'dsc.'])) {
			return $this->language === 'cs'
				? ($gender === self::GENDER_MALE ? 'doktore' : 'doktorko')
				: ($gender === self::GENDER_MALE ? 'doktor' : 'doktorka');
		} elseif (in_array('ing.', $titles, true)) {
			return $this->language === 'cs'
				? ($gender === self::GENDER_MALE ? 'inženýre' : 'inženýrko')
				: ($gender === self::GENDER_MALE ? 'inžinier' : 'inžinierka');
		} elseif (in_array('mgr.', $titles, true)) {
			return $this->language === 'cs'
				? ($gender === self::GENDER_MALE ? 'magistře' : 'magistro')
				: ($gender === self::GENDER_MALE ? 'magister' : 'magisterka');
		}

		return null;
	}

	/**
	 * @throws Exception
	 */
	private function getVocative(string $name, string $gender, bool $isLastName): string
	{
		return (new CzechName())->vocative($name, $gender ? $gender === self::GENDER_FEMALE: null, $isLastName);
	}

	/**
	 * Vrací "m"/"f" pro jednoznačně mužské/ženské jméno, "n", "nm", "nf" pro rodově neutrální jméno
	 * (případně s převažujícím pohlavím) a null, pokud se nejedná o křestní jméno.
	 */
	private function getFromDb(string $name, bool $strict): ?string
	{
		$name = mb_strtolower($name);

		// jméno bez diakritiky nebo s překlepem v ní u příjmení s diakritikou ("Jiri Dvořák", "Jiři Dvořák")
		$gender = ($strict ? $this->loadDb(self::DB)[$name] ?? null : null)
			?? $this->loadDb(self::DB_ASCII)[self::$transliterator->transliterate($name)]
			?? null;

		// "Anna-Marie", "Jean-Pierre"
		if ($gender === null && strpos($name, '-') !== false) {
			$parts = explode('-', $name);
			foreach ($parts as $_part) {
				if ($this->getFromDb($_part, $strict) === null) {
					return null;
				}
			}
			$gender = $this->getFromDb($parts[0], $strict);
		}

		return $gender;
	}

	private function loadDb(string $db): array
	{
		if (!isset(self::$dbs[$db])) {
			self::$dbs[$db] = require $db;
		}

		return self::$dbs[$db];
	}

	private function endsWith(string $haystack, string $needle): bool
	{
		return mb_substr($haystack, -mb_strlen($needle)) === $needle;
	}
}