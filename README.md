# Full Name Analyser

- parsuje zadaný řetězec na křestní jméno, příjmení a titul před jménem a za jménem, přičemž se nenechá rozhodit více křestními jmény / příjmeními / tituly najednou, přehozeným křestním jménem a příjmením nebo zadáním jména bez diakritiky
- snaží se detekovat pohlaví:
  - jednoznačně mužské nebo ženské křestní jméno podle [seznamu jmen Ministerstva vnitra ČR](https://archiv.mv.gov.cz/clanek/seznam-jmen.aspx) určuje pohlaví vždy
  - u rodově neutrálních jmen (například Alex, Nikola, ale podle MV i Jan nebo Michal) a jmen mimo seznam MV rozhoduje příjmení končící na "á" nebo "ova"
  - nerozhodne-li příjmení, použije se převažující pohlaví jména v Česku a na Slovensku (případně ve všech zemích) podle [firstname-database](https://github.com/KarlAmort/firstname-database), jinak muž
- generuje vokativ, přičemž bere v potaz zadané tituly (pro "MUDr. Jan Novák" vygeneruje "doktore")
- zaměřuje se především na správnou funkčnost pro česká a slovenská jména
- snaží se detekovat vstup, který není jménem osoby (například firmu podle právní formy "s.r.o.", "a.s." a podobně), a vrací pro něj `null`
- nesnaží se o zbytečnou magii (převést řetězec bez diakritiky na řetězec s diakritikou za pomocí četnosti jména v Česku/Slovensku a podobně)
- 100% kódu pokrytého automatickými testy 

## Použití

```php
$result = (new FullNameAnalyser('cs', 'CZ', \ADT\FullNameAnalyser\FullNameAnalyser::VOCATIVE_FORM_INFORMAL))->analyse('prof. Ing. Tomáš Kudělka, Ph.D.');

$result->getTitleBefore(); // vrátí "prof. Ing."
$result->getFirstName(); // vrátí "Tomáš"
$result->getLastName(); // vrátí "Kudělka"
$result->getTitleAfter(); // vrátí "Ph.D."
$result->getGender(); // vrátí "male" (alternativně "female")
$result->getVocative(); // vrátí "Tomáši" (alternativně "profesore")
```

Povolené jazyky: `cs`, `sk`

Povolené země: `CZ`, `SK`

Povolené formy oslovení: `VOCATIVE_FORM_INFORMAL`, `VOCATIVE_FORM_FORMAL`

V případě, že znáte pohlaví, můžete jej předat jako druhý parametr do metody `analyse`.

## Data

Databáze křestních jmen v `src/assets/` se generuje příkazem `make assets` ze seznamu jmen MV ČR a z firstname-database. Kód knihovny je pod licencí MIT, databáze křestních jmen v `src/assets/` je kvůli datům z firstname-database pod licencí GNU Free Documentation License 1.2 nebo novější (viz `src/assets/LICENSE-GFDL.txt`).

## Poděkování

- https://archiv.mv.gov.cz/clanek/seznam-jmen.aspx
- https://github.com/KarlAmort/firstname-database
- https://github.com/granam/czech-vocative
