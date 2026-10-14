<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

/** Un colis export exige un indicatif ; on ne devine jamais son pays. */
class ExportCustomerPhone implements Rule
{
    public function passes($attribute, $value)
    {
        $country = strtoupper(trim((string) request('destination_country', '')));
        // Les validations hors requête HTTP (import, service, tests de formulaire)
        // ne traversent pas forcément le middleware de normalisation S133.
        $international = \App\Support\BeninPhone::international($value);

        return $country === '' || $country === 'BJ'
            || (is_string($international) && preg_match('/^[1-9][0-9]{9,14}$/D', $international) === 1);
    }

    public function message()
    {
        return __('validation.export_customer_phone');
    }
}
