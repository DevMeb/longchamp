<?php

namespace App\Hotel\Http\Requests;

class ResidenceCertificateRequest extends HotelRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['loyer' => ['required', 'boolean']];
    }
}
