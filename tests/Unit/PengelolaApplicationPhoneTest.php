<?php

namespace Tests\Unit;

use App\Http\Requests\StorePengelolaApplicationRequest;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;

class PengelolaApplicationPhoneTest extends TestCase
{
    public function test_pic_phone_requires_13_to_15_digits(): void
    {
        $rules = (new StorePengelolaApplicationRequest)->rules()['pic_phone'];
        $factory = new Factory(new Translator(new ArrayLoader, 'id'));

        foreach (['0123456789012', '01234567890123', '012345678901234'] as $phone) {
            self::assertTrue($factory->make(['pic_phone' => $phone], ['pic_phone' => $rules])->passes());
        }
        foreach (['', '012345678901', '0123456789012345', '+123456789012', '123456789012a', '123 456789012'] as $phone) {
            self::assertTrue($factory->make(['pic_phone' => $phone], ['pic_phone' => $rules])->fails());
        }
    }
}
