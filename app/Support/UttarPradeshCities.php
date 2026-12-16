<?php

namespace App\Support;

class UttarPradeshCities
{
    public const DEFAULT = 'Agra';

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        $cities = [
            'Agra',
            'Aligarh',
            'Ambedkar Nagar',
            'Amethi',
            'Amroha',
            'Auraiya',
            'Ayodhya',
            'Azamgarh',
            'Baghpat',
            'Bahraich',
            'Ballia',
            'Balrampur',
            'Banda',
            'Barabanki',
            'Bareilly',
            'Basti',
            'Bhadohi',
            'Bijnor',
            'Budaun',
            'Bulandshahr',
            'Chandauli',
            'Chitrakoot',
            'Deoria',
            'Etah',
            'Etawah',
            'Farrukhabad',
            'Fatehpur',
            'Firozabad',
            'Ghaziabad',
            'Ghazipur',
            'Gonda',
            'Gorakhpur',
            'Greater Noida',
            'Hamirpur',
            'Hapur',
            'Hardoi',
            'Hathras',
            'Jalaun',
            'Jaunpur',
            'Jhansi',
            'Kannauj',
            'Kanpur',
            'Kanpur Dehat',
            'Kasganj',
            'Kaushambi',
            'Kushinagar',
            'Lakhimpur Kheri',
            'Lalitpur',
            'Lucknow',
            'Maharajganj',
            'Mahoba',
            'Mainpuri',
            'Mathura',
            'Mau',
            'Meerut',
            'Mirzapur',
            'Moradabad',
            'Muzaffarnagar',
            'Noida',
            'Pilibhit',
            'Pratapgarh',
            'Prayagraj',
            'Rae Bareli',
            'Rampur',
            'Saharanpur',
            'Sambhal',
            'Sant Kabir Nagar',
            'Shahjahanpur',
            'Shamli',
            'Shrawasti',
            'Siddharthnagar',
            'Sitapur',
            'Sonbhadra',
            'Sultanpur',
            'Unnao',
            'Varanasi',
        ];

        $rest = array_values(array_filter(
            $cities,
            fn (string $city): bool => $city !== self::DEFAULT,
        ));
        sort($rest, SORT_NATURAL | SORT_FLAG_CASE);

        return array_merge([self::DEFAULT], $rest);
    }
}
