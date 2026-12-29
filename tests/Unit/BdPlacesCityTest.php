<?php

namespace Tests\Unit;

use App\Support\BdPlaces;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The city and district sent to Meta with a Purchase: named plainly, or not at all. */
class BdPlacesCityTest extends TestCase
{
    #[DataProvider('addresses')]
    public function test_only_a_plainly_named_place_is_read(?string $address, ?array $city, ?array $district): void
    {
        $this->assertSame($city === null ? null : ['city' => $city, 'district' => $district], BdPlaces::cityAndDistrict($address));
    }

    public static function addresses(): array
    {
        return [
            'a Dhaka neighbourhood' => ['House 12, Road 5, Mirpur 10', ['Dhaka'], ['Dhaka']],
            'only the word Dhaka' => ['12/A, Dhaka-1207', ['Dhaka'], ['Dhaka']],
            'in Bangla' => ['বাসা ৪, ধানমন্ডি, ঢাকা', ['Dhaka'], ['Dhaka']],
            'a town of Dhaka district' => ['Bank Colony, Savar, Dhaka', ['Savar'], ['Dhaka']],
            'another district' => ['Zindabazar, Sylhet', ['Sylhet'], ['Sylhet']],
            'a renamed district, both spellings' => ['Kandirpar, Comilla', ['Cumilla', 'Comilla'], ['Cumilla', 'Comilla']],
            'Dhaka as the division' => ['Tongi, Gazipur, Dhaka', ['Gazipur'], ['Gazipur']],
            'an area name other cities share' => ['Kotwali, Chattogram', ['Chattogram', 'Chittagong'], ['Chattogram', 'Chittagong']],
            'a road named after a district' => ['Chittagong Road, Demra, Dhaka', ['Dhaka'], ['Dhaka']],
            'two districts' => ['Sherpur, Bogura', null, null],
            'Dhaka and a far district' => ['Uttara, Dhaka (from Sylhet)', null, null],
            'no place' => ['House 4, Road 2, Block C', null, null],
            'empty' => ['', null, null],
            'missing' => [null, null, null],
        ];
    }
}
