<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Where in Bangladesh an address is, read from the address text itself
 * (owner, 2026-12-17: orders and refusals by area). Checkout collects one
 * free-text address and an inside/outside-Dhaka switch — the area and
 * district columns are empty on nearly every order — so this looks for a
 * Dhaka neighbourhood first, then one of the 64 districts, in English and
 * in Bangla. Anything it cannot place falls back to "Dhaka city (area not
 * named)" or "Outside Dhaka (district not named)" from the switch.
 */
class BdPlaces
{
    /** Dhaka city neighbourhoods: label => spellings (lowercase). */
    public const DHAKA_AREAS = [
        'Mirpur' => ['mirpur', 'pallabi', 'kafrul', 'মিরপুর', 'পল্লবী'],
        'Uttara' => ['uttara', 'উত্তরা'],
        'Dhanmondi' => ['dhanmondi', 'dhanmandi', 'ধানমন্ডি', 'ধানমণ্ডি'],
        'Mohammadpur' => ['mohammadpur', 'mohammedpur', 'adabor', 'মোহাম্মদপুর', 'আদাবর'],
        'Gulshan' => ['gulshan', 'গুলশান'],
        'Banani' => ['banani', 'বনানী'],
        'Badda' => ['badda', 'বাড্ডা'],
        'Rampura' => ['rampura', 'রামপুরা'],
        'Banasree' => ['banasree', 'banashree', 'বনশ্রী'],
        'Bashundhara' => ['bashundhara', 'basundhara', 'বসুন্ধরা'],
        'Motijheel' => ['motijheel', 'motijhil', 'মতিঝিল'],
        'Jatrabari' => ['jatrabari', 'যাত্রাবাড়ী', 'যাত্রাবাড়ি'],
        'Khilgaon' => ['khilgaon', 'খিলগাঁও'],
        'Malibagh' => ['malibagh', 'মালিবাগ'],
        'Moghbazar' => ['moghbazar', 'mogbazar', 'মগবাজার'],
        'Tejgaon' => ['tejgaon', 'তেজগাঁও'],
        'Farmgate' => ['farmgate', 'ফার্মগেট'],
        'Mohakhali' => ['mohakhali', 'মহাখালী'],
        'Shyamoli' => ['shyamoli', 'shamoli', 'শ্যামলী'],
        'Lalbagh' => ['lalbagh', 'লালবাগ'],
        'Old Dhaka' => ['old dhaka', 'puran dhaka', 'chawkbazar', 'chowkbazar', 'wari', 'sutrapur', 'kotwali', 'পুরান ঢাকা'],
        'Keraniganj' => ['keraniganj', 'কেরানীগঞ্জ'],
        'Savar' => ['savar', 'সাভার'],
        'Ashulia' => ['ashulia', 'আশুলিয়া'],
        'Demra' => ['demra', 'ডেমরা'],
        'Basabo & Sabujbagh' => ['basabo', 'bashabo', 'sabujbagh', 'mugda', 'বাসাবো'],
        'Shantinagar & Paltan' => ['shantinagar', 'paltan', 'kakrail', 'শান্তিনগর'],
        'Khilkhet & Nikunja' => ['khilkhet', 'nikunja', 'খিলক্ষেত'],
        'Cantonment' => ['cantonment', 'ক্যান্টনমেন্ট'],
        'Baridhara' => ['baridhara', 'বারিধারা'],
        'Azimpur' => ['azimpur', 'আজিমপুর'],
        'Hazaribagh' => ['hazaribagh', 'হাজারীবাগ'],
        'Kamrangirchar' => ['kamrangirchar', 'কামরাঙ্গীরচর'],
        'Agargaon' => ['agargaon', 'আগারগাঁও'],
        'Aftabnagar' => ['aftabnagar', 'আফতাবনগর'],
        'Dakshinkhan & Uttarkhan' => ['dakshinkhan', 'uttarkhan', 'দক্ষিণখান'],
        'Kalabagan & Green Road' => ['kalabagan', 'green road', 'panthapath', 'কলাবাগান'],
    ];

    /** Districts: label => spellings (lowercase). Dhaka is last on purpose. */
    public const DISTRICTS = [
        'Gazipur' => ['gazipur', 'tongi', 'গাজীপুর', 'টঙ্গী'],
        'Narayanganj' => ['narayanganj', 'narayangonj', 'নারায়ণগঞ্জ', 'নারায়ণগঞ্জ'],
        'Chattogram' => ['chattogram', 'chittagong', 'ctg', 'চট্টগ্রাম'],
        'Cumilla' => ['cumilla', 'comilla', 'কুমিল্লা'],
        'Sylhet' => ['sylhet', 'সিলেট'],
        'Rajshahi' => ['rajshahi', 'রাজশাহী'],
        'Khulna' => ['khulna', 'খুলনা'],
        'Barishal' => ['barishal', 'barisal', 'বরিশাল'],
        'Rangpur' => ['rangpur', 'রংপুর'],
        'Mymensingh' => ['mymensingh', 'ময়মনসিংহ', 'ময়মনসিংহ'],
        'Bogura' => ['bogura', 'bogra', 'বগুড়া', 'বগুড়া'],
        'Cox\'s Bazar' => ['cox\'s bazar', 'coxs bazar', 'cox bazar', 'coxsbazar', 'কক্সবাজার'],
        'Feni' => ['feni', 'ফেনী'],
        'Noakhali' => ['noakhali', 'নোয়াখালী', 'নোয়াখালী'],
        'Lakshmipur' => ['lakshmipur', 'laxmipur', 'লক্ষ্মীপুর'],
        'Chandpur' => ['chandpur', 'চাঁদপুর'],
        'Brahmanbaria' => ['brahmanbaria', 'b baria', 'ব্রাহ্মণবাড়িয়া'],
        'Narsingdi' => ['narsingdi', 'narshingdi', 'নরসিংদী'],
        'Munshiganj' => ['munshiganj', 'মুন্সীগঞ্জ', 'মুন্সিগঞ্জ'],
        'Manikganj' => ['manikganj', 'মানিকগঞ্জ'],
        'Tangail' => ['tangail', 'টাঙ্গাইল'],
        'Kishoreganj' => ['kishoreganj', 'kishorganj', 'কিশোরগঞ্জ'],
        'Netrokona' => ['netrokona', 'netrakona', 'নেত্রকোনা'],
        'Jamalpur' => ['jamalpur', 'জামালপুর'],
        'Sherpur' => ['sherpur', 'শেরপুর'],
        'Faridpur' => ['faridpur', 'ফরিদপুর'],
        'Madaripur' => ['madaripur', 'মাদারীপুর'],
        'Shariatpur' => ['shariatpur', 'শরীয়তপুর', 'শরীয়তপুর'],
        'Gopalganj' => ['gopalganj', 'গোপালগঞ্জ'],
        'Rajbari' => ['rajbari', 'রাজবাড়ী'],
        'Habiganj' => ['habiganj', 'হবিগঞ্জ'],
        'Moulvibazar' => ['moulvibazar', 'maulvibazar', 'মৌলভীবাজার'],
        'Sunamganj' => ['sunamganj', 'সুনামগঞ্জ'],
        'Pabna' => ['pabna', 'পাবনা'],
        'Sirajganj' => ['sirajganj', 'সিরাজগঞ্জ'],
        'Natore' => ['natore', 'নাটোর'],
        'Naogaon' => ['naogaon', 'নওগাঁ'],
        'Chapainawabganj' => ['chapainawabganj', 'chapai nawabganj', 'চাঁপাইনবাবগঞ্জ'],
        'Joypurhat' => ['joypurhat', 'জয়পুরহাট', 'জয়পুরহাট'],
        'Jashore' => ['jashore', 'jessore', 'যশোর'],
        'Satkhira' => ['satkhira', 'সাতক্ষীরা'],
        'Bagerhat' => ['bagerhat', 'বাগেরহাট'],
        'Kushtia' => ['kushtia', 'কুষ্টিয়া', 'কুষ্টিয়া'],
        'Jhenaidah' => ['jhenaidah', 'jhenidah', 'ঝিনাইদহ'],
        'Magura' => ['magura', 'মাগুরা'],
        'Narail' => ['narail', 'নড়াইল', 'নড়াইল'],
        'Chuadanga' => ['chuadanga', 'চুয়াডাঙ্গা', 'চুয়াডাঙ্গা'],
        'Meherpur' => ['meherpur', 'মেহেরপুর'],
        'Patuakhali' => ['patuakhali', 'পটুয়াখালী', 'পটুয়াখালী'],
        'Bhola' => ['bhola', 'ভোলা'],
        'Pirojpur' => ['pirojpur', 'পিরোজপুর'],
        'Jhalokati' => ['jhalokati', 'jhalakathi', 'ঝালকাঠি'],
        'Barguna' => ['barguna', 'বরগুনা'],
        'Dinajpur' => ['dinajpur', 'দিনাজপুর'],
        'Thakurgaon' => ['thakurgaon', 'ঠাকুরগাঁও'],
        'Panchagarh' => ['panchagarh', 'পঞ্চগড়', 'পঞ্চগড়'],
        'Nilphamari' => ['nilphamari', 'নীলফামারী'],
        'Lalmonirhat' => ['lalmonirhat', 'লালমনিরহাট'],
        'Kurigram' => ['kurigram', 'কুড়িগ্রাম', 'কুড়িগ্রাম'],
        'Gaibandha' => ['gaibandha', 'গাইবান্ধা'],
        'Rangamati' => ['rangamati', 'রাঙ্গামাটি', 'রাঙামাটি'],
        'Khagrachhari' => ['khagrachhari', 'khagrachari', 'খাগড়াছড়ি', 'খাগড়াছড়ি'],
        'Bandarban' => ['bandarban', 'বান্দরবান'],
        'Dhaka' => ['dhaka', 'ঢাকা'],
    ];

    public const DHAKA_UNNAMED = 'Dhaka city (area not named)';

    public const OUTSIDE_UNNAMED = 'Outside Dhaka (district not named)';

    public const UNKNOWN = 'Not known';

    /**
     * @return array{place:string, region:string} region is "dhaka" (Dhaka city),
     *   "outside" or "unknown"
     */
    public static function locate(?string $address, ?bool $insideDhaka): array
    {
        $text = ' '.Str::lower(preg_replace('/[\s,.\-\/]+/u', ' ', (string) $address)).' ';

        // A named district outside Dhaka wins over a neighbourhood whose name
        // it shares (there is a Sherpur and a Jamalpur road in Dhaka too, but
        // an address that says "Sherpur" means the district far more often).
        foreach (self::DISTRICTS as $label => $spellings) {
            if ($label === 'Dhaka') {
                continue;
            }
            if (self::has($text, $spellings)) {
                return ['place' => $label, 'region' => 'outside'];
            }
        }

        foreach (self::DHAKA_AREAS as $label => $spellings) {
            if (self::has($text, $spellings)) {
                return ['place' => $label, 'region' => 'dhaka'];
            }
        }

        if ($insideDhaka === true) {
            return ['place' => self::DHAKA_UNNAMED, 'region' => 'dhaka'];
        }
        if (self::has($text, self::DISTRICTS['Dhaka'])) {
            // Says Dhaka, switch says outside or nothing: Dhaka district
            // beyond the city (Dohar, Nawabganj, Dhamrai…).
            return ['place' => $insideDhaka === false ? 'Dhaka district (outside city)' : self::DHAKA_UNNAMED, 'region' => $insideDhaka === false ? 'outside' : 'dhaka'];
        }
        if ($insideDhaka === false) {
            return ['place' => self::OUTSIDE_UNNAMED, 'region' => 'outside'];
        }

        return ['place' => self::UNKNOWN, 'region' => 'unknown'];
    }

    /** True when one spelling appears as a whole word (Latin) or anywhere (Bangla). */
    protected static function has(string $text, array $spellings): bool
    {
        foreach ($spellings as $s) {
            if (preg_match('/\p{Bengali}/u', $s)) {
                if (str_contains($text, $s)) {
                    return true;
                }
            } elseif (preg_match('/(?<![a-z])'.preg_quote($s, '/').'(?![a-z])/u', $text)) {
                return true;
            }
        }

        return false;
    }
}
