<?php

namespace App\Support\Tax;

/**
 * GST state and union territory codes, used for addresses and as the initial list in the tax profile (v2.1 #3).
 * `utgst` marks union territories without a legislature, where UTGST applies instead of SGST. The tax profile in
 * Settings holds the editable copy; this list only seeds it. Confirm the list with your tax adviser.
 */
final class IndianStates
{
    /**
     * Keyed by GST state code. PHP stores codes without a leading zero ('10', '27') as integer keys, so use codes()
     * or options() when a string code is needed.
     *
     * @return array<int|string, array{name: string, utgst: bool}>
     */
    public static function all(): array
    {
        return [
            '01' => ['name' => 'Jammu and Kashmir', 'utgst' => false],
            '02' => ['name' => 'Himachal Pradesh', 'utgst' => false],
            '03' => ['name' => 'Punjab', 'utgst' => false],
            '04' => ['name' => 'Chandigarh', 'utgst' => true],
            '05' => ['name' => 'Uttarakhand', 'utgst' => false],
            '06' => ['name' => 'Haryana', 'utgst' => false],
            '07' => ['name' => 'Delhi', 'utgst' => false],
            '08' => ['name' => 'Rajasthan', 'utgst' => false],
            '09' => ['name' => 'Uttar Pradesh', 'utgst' => false],
            '10' => ['name' => 'Bihar', 'utgst' => false],
            '11' => ['name' => 'Sikkim', 'utgst' => false],
            '12' => ['name' => 'Arunachal Pradesh', 'utgst' => false],
            '13' => ['name' => 'Nagaland', 'utgst' => false],
            '14' => ['name' => 'Manipur', 'utgst' => false],
            '15' => ['name' => 'Mizoram', 'utgst' => false],
            '16' => ['name' => 'Tripura', 'utgst' => false],
            '17' => ['name' => 'Meghalaya', 'utgst' => false],
            '18' => ['name' => 'Assam', 'utgst' => false],
            '19' => ['name' => 'West Bengal', 'utgst' => false],
            '20' => ['name' => 'Jharkhand', 'utgst' => false],
            '21' => ['name' => 'Odisha', 'utgst' => false],
            '22' => ['name' => 'Chhattisgarh', 'utgst' => false],
            '23' => ['name' => 'Madhya Pradesh', 'utgst' => false],
            '24' => ['name' => 'Gujarat', 'utgst' => false],
            '26' => ['name' => 'Dadra and Nagar Haveli and Daman and Diu', 'utgst' => true],
            '27' => ['name' => 'Maharashtra', 'utgst' => false],
            '29' => ['name' => 'Karnataka', 'utgst' => false],
            '30' => ['name' => 'Goa', 'utgst' => false],
            '31' => ['name' => 'Lakshadweep', 'utgst' => true],
            '32' => ['name' => 'Kerala', 'utgst' => false],
            '33' => ['name' => 'Tamil Nadu', 'utgst' => false],
            '34' => ['name' => 'Puducherry', 'utgst' => false],
            '35' => ['name' => 'Andaman and Nicobar Islands', 'utgst' => true],
            '36' => ['name' => 'Telangana', 'utgst' => false],
            '37' => ['name' => 'Andhra Pradesh', 'utgst' => false],
            '38' => ['name' => 'Ladakh', 'utgst' => true],
            '97' => ['name' => 'Other Territory', 'utgst' => true],
        ];
    }

    /** @return list<string> two-digit GST state codes */
    public static function codes(): array
    {
        return array_map(fn (int|string $code) => str_pad((string) $code, 2, '0', STR_PAD_LEFT), array_keys(self::all()));
    }

    /** @return array<string, string> two-digit code => name, for select inputs */
    public static function options(): array
    {
        return array_combine(self::codes(), array_column(self::all(), 'name'));
    }
}
