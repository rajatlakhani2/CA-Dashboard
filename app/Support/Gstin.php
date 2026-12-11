<?php

namespace App\Support;

/**
 * Everything a GSTIN tells us without going online (PAN, state, entity type, valid check digit),
 * and reading the GST portal's "Search Taxpayer" page when it is copied and pasted.
 */
class Gstin
{
    private const CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
        '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other Territory', '99' => 'Centre Jurisdiction',
    ];

    /** PAN 4th letter → entity type used on the client master. */
    private const PAN_TYPES = [
        'P' => 'Proprietorship', 'C' => 'Private Limited', 'F' => 'Partnership', 'H' => 'HUF', 'T' => 'Trust',
        'A' => 'AOP / BOI', 'B' => 'AOP / BOI', 'L' => 'Local Authority', 'J' => 'Artificial Juridical Person', 'G' => 'Government',
    ];

    public static function normalise(?string $gstin): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $gstin));
    }

    public static function checkDigit(string $first14): string
    {
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $p = strpos(self::CHARS, $first14[$i]) * ($i % 2 === 0 ? 1 : 2);
            $sum += intdiv($p, 36) + ($p % 36);
        }

        return self::CHARS[(36 - ($sum % 36)) % 36];
    }

    /** @return array{valid: bool, error: ?string, gstin: string, pan: ?string, state_code: ?string, state: ?string, entity_type: ?string} */
    public static function decode(?string $raw): array
    {
        $g = self::normalise($raw);
        $out = ['valid' => false, 'error' => null, 'gstin' => $g, 'pan' => null, 'state_code' => null, 'state' => null, 'entity_type' => null];
        if (strlen($g) !== 15) {
            return ['error' => 'A GSTIN has 15 characters (you typed '.strlen($g).').'] + $out;
        }
        if (! preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $g)) {
            return ['error' => 'This does not look like a GSTIN (format 24ABCDE1234F1Z5).'] + $out;
        }
        $state = substr($g, 0, 2);
        $pan = substr($g, 2, 10);
        $out = ['gstin' => $g, 'pan' => $pan, 'state_code' => $state, 'state' => self::STATES[$state] ?? null,
            'entity_type' => self::PAN_TYPES[$pan[3]] ?? null] + $out;
        if (! isset(self::STATES[$state])) {
            return ['error' => "State code {$state} is not a GST state code."] + $out;
        }
        if (self::checkDigit(substr($g, 0, 14)) !== $g[14]) {
            return ['error' => 'The last character (check digit) is wrong – please re-check the GSTIN.'] + $out;
        }

        return ['valid' => true] + $out;
    }

    /**
     * Read the text copied from the GST portal's Search Taxpayer result (Ctrl+A, Ctrl+C).
     *
     * @return array<string, string>
     */
    public static function parsePortalText(string $text): array
    {
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), preg_split('/\R/u', $text)), 'strlen'));
        $find = function (array $labels) use ($lines): ?string {
            foreach ($lines as $i => $line) {
                foreach ($labels as $label) {
                    if (stripos($line, $label) === 0) {
                        $rest = trim(substr($line, strlen($label)), " \t:-–");
                        if ($rest !== '') {
                            return $rest;
                        }
                        for ($j = $i + 1; $j < min($i + 3, count($lines)); $j++) {
                            if (! str_ends_with($lines[$j], ':') && strlen($lines[$j]) > 1) {
                                return trim($lines[$j], " :");
                            }
                        }
                    }
                }
            }

            return null;
        };

        $out = array_filter([
            'gstin' => ($g = $find(['GSTIN/UIN', 'GSTIN / UIN', 'GSTIN'])) ? self::normalise(substr(self::normalise($g), 0, 15)) : null,
            'legal_name' => $find(['Legal Name of Business', 'Legal Name']),
            'trade_name' => $find(['Trade Name']),
            'registration_date' => $find(['Effective Date of registration', 'Date of registration', 'Registration Date']),
            'constitution' => $find(['Constitution of Business']),
            'status' => $find(['GSTIN / UIN Status', 'GSTIN/UIN Status', 'Status']),
            'taxpayer_type' => $find(['Taxpayer Type']),
            'address' => $find(['Principal Place of Business', 'Address of Principal Place of Business']),
            'business_activity' => $find(['Nature Of Core Business Activity', 'Nature of Business Activities']),
        ], fn ($v) => filled($v));

        if (isset($out['gstin']) && strlen($out['gstin']) !== 15) {
            unset($out['gstin']);
        }
        if (isset($out['address']) && preg_match('/\b(\d{6})\b/', $out['address'], $m)) {
            $out['pincode'] = $m[1];
        }
        if (isset($out['constitution'])) {
            $c = strtolower($out['constitution']);
            $out['entity_type'] = match (true) {
                str_contains($c, 'limited liability') || str_contains($c, 'llp') => 'LLP',
                str_contains($c, 'public limited') || str_contains($c, 'public sector') => 'Public Limited',
                str_contains($c, 'private limited') || str_contains($c, 'company') => 'Private Limited',
                str_contains($c, 'partnership') => 'Partnership',
                str_contains($c, 'proprietor') => 'Proprietorship',
                str_contains($c, 'hindu undivided') || str_contains($c, 'huf') => 'HUF',
                str_contains($c, 'trust') || str_contains($c, 'society') => 'Trust',
                default => '',
            };
            if ($out['entity_type'] === '') {
                unset($out['entity_type']);
            }
        }

        return $out;
    }
}
