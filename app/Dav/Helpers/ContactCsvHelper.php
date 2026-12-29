<?php

namespace App\Dav\Helpers;

use App\Dav\Exceptions\ImportFileException;
use Sabre\VObject\Component\VCard;

// Turns a Google Contacts or Outlook CSV export into vCard 3.0 text for the vCard file import.
class ContactCsvHelper
{
    public const string UNREADABLE_MESSAGE = 'This file could not be read as a contacts CSV export from Google or Outlook.';

    private const string GOOGLE_MULTI_VALUE_SEPARATOR = ' ::: ';

    // Outlook writes its headers in the language of the Windows installation. Keys are normalised (see normalise()).
    private const array COLUMNS = [
        'prefix' => ['name prefix', 'title', 'anrede', 'titel', 'civilité', 'tratamiento', 'titolo', 'обращение', 'tytuł'],
        'given' => ['first name', 'given name', 'vorname', 'prénom', 'nombre', 'nome', 'имя', 'imię'],
        'middle' => ['middle name', 'additional name', 'weitere vornamen', 'deuxième prénom', 'segundo nombre', 'secondo nome', 'отчество', 'drugie imię'],
        'family' => ['last name', 'family name', 'nachname', 'nom', 'apellidos', 'cognome', 'фамилия', 'nazwisko'],
        'suffix' => ['name suffix', 'suffix', 'suffixe', 'sufijo', 'suffisso', 'суффикс', 'sufiks'],
        'full' => ['name', 'display name', 'anzeigename'],
        'nickname' => ['nickname', 'spitzname', 'surnom', 'apodo', 'soprannome', 'псевдоним', 'pseudonim'],
        'company' => ['company', 'organization name', 'organization 1 - name', 'firma', 'société', 'organización', 'società', 'организация', 'organizacja'],
        'department' => ['department', 'organization department', 'organization 1 - department', 'abteilung', 'service', 'departamento', 'reparto', 'отдел', 'dział'],
        'job' => ['job title', 'organization title', 'organization 1 - title', 'position', 'fonction', 'puesto', 'posizione', 'должность', 'stanowisko'],
        'birthday' => ['birthday', 'geburtstag', 'anniversaire', 'cumpleaños', 'compleanno', 'день рождения', 'urodziny'],
        'notes' => ['notes', 'notizen', 'remarques', 'notas', 'note', 'заметки', 'notatki'],
        'web' => ['web page', 'webseite', 'page web', 'página web', 'pagina web', 'веб-страница', 'strona sieci web'],
        'email:' => ['e-mail address', 'e-mail-adresse', 'adresse de messagerie', 'dirección de correo electrónico', 'indirizzo posta elettronica', 'адрес эл. почты', 'adres e-mail'],
        'email:2' => ['e-mail 2 address', 'e-mail 2: adresse', 'adresse de messagerie 2', 'dirección de correo electrónico 2', 'indirizzo posta elettronica 2', 'адрес 2 эл. почты', 'adres e-mail 2'],
        'email:3' => ['e-mail 3 address', 'e-mail 3: adresse', 'adresse de messagerie 3', 'dirección de correo electrónico 3', 'indirizzo posta elettronica 3', 'адрес 3 эл. почты', 'adres e-mail 3'],
        'tel:cell' => ['mobile phone', 'mobiltelefon', 'tél. mobile', 'teléfono móvil', 'cellulare', 'телефон переносной', 'telefon komórkowy'],
        'tel:work' => ['business phone', 'business phone 2', 'telefon geschäftlich', 'telefon geschäftlich 2', 'téléphone (bureau)', 'teléfono del trabajo', 'ufficio', 'рабочий телефон', 'telefon służbowy'],
        'tel:home' => ['home phone', 'home phone 2', 'telefon privat', 'telefon privat 2', 'téléphone (domicile)', 'particular', 'abitazione', 'домашний телефон', 'telefon domowy'],
        'tel:voice' => ['other phone', 'primary phone', 'weiteres telefon', 'haupttelefon', 'autre téléphone', 'otro teléfono', 'altro telefono', 'другой телефон', 'inny telefon'],
        'tel:work,fax' => ['business fax', 'fax geschäftlich', 'télécopie (bureau)', 'fax del trabajo', 'fax ufficio', 'рабочий факс', 'faks służbowy'],
        'tel:home,fax' => ['home fax', 'fax privat', 'télécopie (domicile)', 'fax particular', 'fax abitazione', 'домашний факс', 'faks domowy'],
        'adr:work:street' => ['business street', 'straße geschäftlich', 'rue (bureau)', 'calle del trabajo', 'via (uff.)', 'улица (раб. адрес)', 'ulica (służbowy)'],
        'adr:work:city' => ['business city', 'ort geschäftlich', 'ville (bureau)', 'ciudad de trabajo', 'città (uff.)', 'город (раб. адрес)', 'miasto (służbowy)'],
        'adr:work:region' => ['business state', 'region geschäftlich', 'bundesland/kanton geschäftlich', 'dép/région (bureau)', 'provincia o estado de trabajo', 'provincia (uff.)', 'область (раб. адрес)', 'województwo (służbowy)'],
        'adr:work:postal' => ['business postal code', 'postleitzahl geschäftlich', 'code postal (bureau)', 'código postal del trabajo', 'cap (uff.)', 'индекс (раб. адрес)', 'kod pocztowy (służbowy)'],
        'adr:work:country' => ['business country/region', 'business country', 'land/region geschäftlich', 'pays/région (bureau)', 'país o región del trabajo', 'paese (uff.)', 'страна или регион (раб. адрес)', 'kraj/region (służbowy)'],
        'adr:home:street' => ['home street', 'straße privat', 'rue (domicile)', 'calle del domicilio', 'via (ab.)', 'улица (дом. адрес)', 'ulica (domowy)'],
        'adr:home:city' => ['home city', 'ort privat', 'ville (domicile)', 'ciudad de residencia', 'città (ab.)', 'город (дом. адрес)', 'miasto (domowy)'],
        'adr:home:region' => ['home state', 'region privat', 'bundesland/kanton privat', 'dép/région (domicile)', 'provincia o estado de residencia', 'provincia (ab.)', 'область (дом. адрес)', 'województwo (domowy)'],
        'adr:home:postal' => ['home postal code', 'postleitzahl privat', 'code postal (domicile)', 'código postal de residencia', 'cap (ab.)', 'индекс (дом. адрес)', 'kod pocztowy (domowy)'],
        'adr:home:country' => ['home country/region', 'home country', 'land/region privat', 'pays/région (domicile)', 'país o región del domicilio', 'paese (ab.)', 'страна или регион (дом. адрес)', 'kraj/region (domowy)'],
        'adr:other:street' => ['other street', 'weitere straße', 'rue (autre)', 'otra calle', 'altra via', 'улица (другой адрес)', 'ulica (inny)'],
        'adr:other:city' => ['other city', 'weiterer ort', 'ville (autre)', 'otra ciudad', 'altra città', 'город (другой адрес)', 'miasto (inny)'],
        'adr:other:region' => ['other state', 'weitere region', 'weiteres bundesland/kanton', 'dép/région (autre)', 'otra provincia o estado', 'altra provincia', 'область (другой адрес)', 'województwo (inny)'],
        'adr:other:postal' => ['other postal code', 'weitere postleitzahl', 'code postal (autre)', 'otro código postal', 'altro cap', 'индекс (другой адрес)', 'kod pocztowy (inny)'],
        'adr:other:country' => ['other country/region', 'other country', 'weiteres land/weitere region', 'pays/région (autre)', 'otro país o región', 'altro paese', 'страна или регион (другой адрес)', 'kraj/region (inny)'],
    ];

    // Google numbers repeated fields: "E-mail 1 - Value", "Phone 2 - Label", "Address 1 - Postal Code" (older exports say "Type").
    private const string GOOGLE_GROUP_PATTERN = '/^(e-mail|phone|address|website) (\d+) - (label|type|value|formatted|street|city|po box|region|postal code|country|extended address)$/';

    private const array ADDRESS_PARTS = ['po box', 'extended address', 'street', 'city', 'region', 'postal code', 'country'];

    /**
     * @throws ImportFileException
     */
    public function toVCards(string $content): string
    {
        $content = $this->toUtf8($content);
        $delimiter = $this->delimiter($content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $header = fgetcsv($stream, null, $delimiter, '"', '');

        if (! is_array($header) || $header === [null]) {
            throw new ImportFileException(self::UNREADABLE_MESSAGE);
        }

        $columns = $this->mapColumns($header);

        if ($columns === []) {
            throw new ImportFileException(self::UNREADABLE_MESSAGE);
        }

        $cards = '';

        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $card = $this->card($columns, $row);

            if ($card !== null) {
                $cards .= $card->serialize();
                $card->destroy();
            }
        }

        fclose($stream);

        return $cards;
    }

    private function toUtf8(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            return substr($content, 3);
        }

        if (str_starts_with($content, "\xFF\xFE")) {
            return mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE');
        }

        if (str_starts_with($content, "\xFE\xFF")) {
            return mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE');
        }

        if (mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        // Outlook on Windows writes the ANSI code page, which for the supported western languages is Windows-1252.
        return mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    // Outlook uses the list separator of the Windows locale: ";" where "," is the decimal separator (de, fr, ...).
    private function delimiter(string $content): string
    {
        $firstLine = strtok($content, "\r\n") ?: '';

        return substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<int, array{0: string, 1?: string, 2?: string}>
     */
    private function mapColumns(array $header): array
    {
        $lookup = [];
        foreach (self::COLUMNS as $field => $names) {
            foreach ($names as $name) {
                $lookup[$name] ??= $field;
            }
        }

        $columns = [];

        foreach ($header as $index => $name) {
            $name = $this->normalise((string) $name);

            if (preg_match(self::GOOGLE_GROUP_PATTERN, $name, $match)) {
                $part = $match[3] === 'type' ? 'label' : $match[3];
                $columns[$index] = ['google', $match[1].' '.$match[2], $part];
            } elseif (isset($lookup[$name])) {
                $columns[$index] = [$lookup[$name]];
            }
        }

        return $columns;
    }

    private function normalise(string $header): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $header) ?? '', " \t\"\u{FEFF}"));
    }

    /**
     * @param  array<int, array{0: string, 1?: string, 2?: string}>  $columns
     * @param  array<int, string|null>  $row
     */
    private function card(array $columns, array $row): ?VCard
    {
        $fields = [];
        $google = [];

        foreach ($columns as $index => $column) {
            $value = trim((string) ($row[$index] ?? ''));

            if ($value === '') {
                continue;
            }

            if ($column[0] === 'google') {
                $google[$column[1]][$column[2]] = $value;
            } elseif (! isset($fields[$column[0]])) {
                $fields[$column[0]] = $value;
            } else {
                $fields[$column[0]] .= "\n".$value;
            }
        }

        if ($fields === [] && $google === []) {
            return null;
        }

        $card = new VCard(['VERSION' => '3.0']);
        $defaults = count($card->children());
        $this->addName($card, $fields);
        $this->addOutlookFields($card, $fields);
        $this->addGoogleGroups($card, $google);

        // Nothing added: every value in the row was one the card can't hold, like Outlook's 0/0/00 birthday.
        if (count($card->children()) === $defaults) {
            $card->destroy();

            return null;
        }

        if (! isset($card->FN)) {
            $fallback = $fields['nickname'] ?? $fields['company'] ?? (string) ($card->EMAIL ?? $card->TEL ?? '');
            if ($fallback !== '') {
                $card->add('FN', $fallback);
            }
        }

        return $card;
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function addName(VCard $card, array $fields): void
    {
        $parts = [$fields['family'] ?? '', $fields['given'] ?? '', $fields['middle'] ?? '', $fields['prefix'] ?? '', $fields['suffix'] ?? ''];
        $full = $fields['full'] ?? trim(implode(' ', array_filter([$parts[3], $parts[1], $parts[2], $parts[0], $parts[4]])));

        if (implode('', $parts) !== '') {
            $card->add('N', $parts);
        }

        if ($full !== '') {
            $card->add('FN', $full);
        }
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function addOutlookFields(VCard $card, array $fields): void
    {
        $addresses = [];

        foreach ($fields as $field => $value) {
            $kind = explode(':', $field);

            match ($kind[0]) {
                'email' => $card->add('EMAIL', $value, ['TYPE' => 'internet']),
                'tel' => array_map(fn (string $number) => $card->add('TEL', $number, ['TYPE' => explode(',', $kind[1])]), explode("\n", $value)),
                'adr' => $addresses[$kind[1]][$kind[2]] = $value,
                default => null,
            };
        }

        foreach ($addresses as $type => $address) {
            $card->add('ADR', ['', '', $address['street'] ?? '', $address['city'] ?? '', $address['region'] ?? '', $address['postal'] ?? '', $address['country'] ?? ''], ['TYPE' => $type]);
        }

        if (isset($fields['nickname'])) {
            $card->add('NICKNAME', $fields['nickname']);
        }

        if (isset($fields['company']) || isset($fields['department'])) {
            $card->add('ORG', [$fields['company'] ?? '', $fields['department'] ?? '']);
        }

        if (isset($fields['job'])) {
            $card->add('TITLE', $fields['job']);
        }

        $birthday = isset($fields['birthday']) ? $this->birthday($fields['birthday']) : null;
        if ($birthday !== null) {
            $card->add('BDAY', $birthday);
        }

        if (isset($fields['notes'])) {
            $card->add('NOTE', $fields['notes']);
        }

        if (isset($fields['web'])) {
            $card->add('URL', $fields['web']);
        }
    }

    /**
     * @param  array<string, array<string, string>>  $groups
     */
    private function addGoogleGroups(VCard $card, array $groups): void
    {
        foreach ($groups as $group => $parts) {
            $kind = explode(' ', $group)[0];
            $type = $this->googleType($parts['label'] ?? '');
            $parameters = $type !== null ? ['TYPE' => $type] : [];

            if ($kind === 'address') {
                if (array_intersect_key($parts, array_flip(self::ADDRESS_PARTS)) !== []) {
                    $card->add('ADR', array_map(fn (string $part) => $parts[$part] ?? '', self::ADDRESS_PARTS), $parameters);
                } elseif (isset($parts['formatted'])) {
                    $card->add('ADR', ['', '', $parts['formatted'], '', '', '', ''], $parameters);
                }

                continue;
            }

            if (! isset($parts['value'])) {
                continue;
            }

            $property = match ($kind) {
                'e-mail' => 'EMAIL',
                'phone' => 'TEL',
                default => 'URL',
            };

            foreach (explode(self::GOOGLE_MULTI_VALUE_SEPARATOR, $parts['value']) as $value) {
                $card->add($property, $value, $parameters);
            }
        }
    }

    private function googleType(string $label): ?string
    {
        return match (strtolower(trim($label, "* \t"))) {
            'home' => 'home',
            'work' => 'work',
            'mobile' => 'cell',
            'other' => 'other',
            'home fax' => 'fax',
            'work fax' => 'fax',
            default => null,
        };
    }

    // Google writes YYYY-MM-DD (or --MM-DD without a year); Outlook writes the Windows short date and 0/0/00 for none.
    private function birthday(string $value): ?string
    {
        if (preg_match('/^(\d{4}|-)-(\d{2})-(\d{2})$/', $value, $m)) {
            return $m[1] === '-' ? '--'.$m[2].$m[3] : $value;
        }

        if (preg_match('#^(\d{1,2})[./](\d{1,2})[./](\d{2,4})$#', $value, $m)) {
            [$first, $second, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            [$day, $month] = str_contains($value, '/') ? [$second, $first] : [$first, $second];
            $year = $year < 100 ? ($year > (int) date('y') ? 1900 + $year : 2000 + $year) : $year;

            return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
        }

        return null;
    }
}
