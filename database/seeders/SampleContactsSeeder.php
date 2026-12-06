<?php

namespace Database\Seeders;

use App\Models\Circle;
use App\Models\Contact;
use App\Models\Tag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SampleContactsSeeder extends Seeder
{
    /**
     * Seed 10 realistic sample contacts with circles, tags, contact info, and attributes.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $circleCatalog = [
                ['name' => 'Family', 'color' => '#072F1F', 'cadence_days' => 14, 'sort_order' => 1, 'description' => 'Immediate and extended family members.'],
                ['name' => 'Close Friends', 'color' => '#B4F105', 'cadence_days' => 30, 'sort_order' => 2, 'description' => 'Trusted inner-circle friends.'],
                ['name' => 'Work', 'color' => '#22C55E', 'cadence_days' => 60, 'sort_order' => 3, 'description' => 'Colleagues, founders, investors, and partners.'],
                ['name' => 'Community', 'color' => '#F97316', 'cadence_days' => 90, 'sort_order' => 4, 'description' => 'Fellowship, alumni, and local community organizers.'],
                ['name' => 'Acquaintances', 'color' => '#6C7E75', 'cadence_days' => 180, 'sort_order' => 5, 'description' => 'Broader network and periodic check-ins.'],
            ];

            $circlesByName = [];
            foreach ($circleCatalog as $item) {
                $circle = Circle::query()->where('name', $item['name'])->first();
                if ($circle === null) {
                    $circle = Circle::query()->create([
                        'name' => $item['name'],
                        'slug' => Circle::generateUniqueSlug($item['name']),
                        'color' => $item['color'],
                        'cadence_days' => $item['cadence_days'],
                        'description' => $item['description'],
                        'sort_order' => $item['sort_order'],
                    ]);
                }
                $circlesByName[$item['name']] = $circle->id;
            }

            $tagCatalog = [
                ['name' => 'Investor', 'color' => '#072F1F'],
                ['name' => 'Mentor', 'color' => '#22C55E'],
                ['name' => 'Lagos', 'color' => '#F97316'],
                ['name' => 'London', 'color' => '#0EA5E9'],
                ['name' => 'Accra', 'color' => '#EAB308'],
                ['name' => 'Tech', 'color' => '#6366F1'],
                ['name' => 'VIP', 'color' => '#B4F105'],
                ['name' => 'College', 'color' => '#6C7E75'],
            ];

            $tagsByName = [];
            foreach ($tagCatalog as $item) {
                $tag = Tag::query()->where('name', $item['name'])->first();
                if ($tag === null) {
                    $tag = Tag::query()->create([
                        'name' => $item['name'],
                        'slug' => Tag::generateUniqueSlug($item['name']),
                        'color' => $item['color'],
                    ]);
                }
                $tagsByName[$item['name']] = $tag->id;
            }

            $contactsData = [
                [
                    'full_name' => 'Adaeze Okafor',
                    'nickname' => 'Ada',
                    'photo_url' => '/assets/images/user_1.jpg',
                    'gender' => 'Female',
                    'company' => 'Paystack Partners',
                    'job_title' => 'Product Lead',
                    'birthday' => '1992-12-05',
                    'anniversary' => '2020-08-14',
                    'bio' => 'Met at the Lagos Founders Dinner in Victoria Island in 2019. Always generous with product feedback and introductions.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'custom',
                    'cadence_days' => 30,
                    'is_favorite' => true,
                    'circles' => ['Close Friends', 'Work'],
                    'tags' => ['Investor', 'Lagos', 'Tech'],
                    'phones' => [
                        ['type' => 'Mobile', 'number' => '+234 803 412 8890', 'is_primary' => true],
                        ['type' => 'WhatsApp', 'number' => '+234 803 412 8890', 'is_primary' => false],
                    ],
                    'emails' => [
                        ['type' => 'Personal', 'address' => 'adaeze.okafor@example.com', 'is_primary' => true],
                        ['type' => 'Work', 'address' => 'ada@paystackpartners.example', 'is_primary' => false],
                    ],
                    'addresses' => [
                        ['label' => 'Home', 'street' => '14 Adeola Odeku Street, Victoria Island', 'city' => 'Lagos', 'state' => 'Lagos State', 'country' => 'Nigeria', 'postal_code' => '101241'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/adaeze-okafor'],
                        ['platform' => 'X', 'url' => 'https://x.com/adaezeokafor'],
                    ],
                    'attributes' => [
                        ['name' => 'Favorite Coffee', 'value' => 'Iced oat flat white'],
                        ['name' => 'Dietary Restrictions', 'value' => 'Pescatarian, no shellfish'],
                    ],
                ],
                [
                    'full_name' => 'Chidi Nwosu',
                    'nickname' => 'Chidi',
                    'photo_url' => '/assets/images/user_2.jpg',
                    'gender' => 'Male',
                    'company' => 'Foster Studio',
                    'job_title' => 'Senior Architect',
                    'birthday' => '1989-04-18',
                    'bio' => 'Family cousin based in Canary Wharf. Loves structural design and weekend football.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'circle_default',
                    'cadence_days' => null,
                    'is_favorite' => true,
                    'circles' => ['Family'],
                    'tags' => ['London', 'VIP'],
                    'phones' => [
                        ['type' => 'Mobile', 'number' => '+44 7700 900412', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Personal', 'address' => 'chidi.nwosu@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Home', 'street' => '22 Marsh Wall, Canary Wharf', 'city' => 'London', 'state' => 'Greater London', 'country' => 'UK', 'postal_code' => 'E14 9SL'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/chidi-nwosu'],
                    ],
                    'attributes' => [
                        ['name' => 'Alma Mater', 'value' => 'University of Bath'],
                    ],
                ],
                [
                    'full_name' => 'Tunde Bakare',
                    'nickname' => 'Tunde',
                    'photo_url' => '/assets/images/user_4.jpg',
                    'gender' => 'Male',
                    'company' => 'VeloPay',
                    'job_title' => 'Co-Founder',
                    'birthday' => '1991-09-22',
                    'bio' => 'Co-founded joint fintech initiatives in Lagos. Deep expertise in payment rails.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'custom',
                    'cadence_days' => 21,
                    'is_favorite' => true,
                    'circles' => ['Work', 'Close Friends'],
                    'tags' => ['Tech', 'Lagos', 'VIP'],
                    'phones' => [
                        ['type' => 'WhatsApp', 'number' => '+234 809 112 4501', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Work', 'address' => 'tunde@velopay.example', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Work', 'street' => '8 Admiralty Way, Lekki Phase 1', 'city' => 'Lagos', 'state' => 'Lagos State', 'country' => 'Nigeria', 'postal_code' => '105102'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/tunde-bakare'],
                        ['platform' => 'X', 'url' => 'https://x.com/tundebakare'],
                    ],
                    'attributes' => [
                        ['name' => 'Languages', 'value' => 'English, Yoruba'],
                    ],
                ],
                [
                    'full_name' => 'Ngozi Eze',
                    'nickname' => 'Ngozi',
                    'photo_url' => '/assets/images/user_3.jpg',
                    'gender' => 'Female',
                    'company' => 'Nisa Premier',
                    'job_title' => 'Medical Consultant',
                    'birthday' => '1987-06-11',
                    'anniversary' => '2016-12-14',
                    'bio' => 'Family doctor in Abuja and Chidi’s sister. Always dependable for health advice.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'circle_default',
                    'cadence_days' => null,
                    'is_favorite' => false,
                    'circles' => ['Family'],
                    'tags' => ['VIP'],
                    'phones' => [
                        ['type' => 'Mobile', 'number' => '+234 802 774 1908', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Personal', 'address' => 'ngozi.eze@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Home', 'street' => '19 Alex Ekwueme Way, Jabi', 'city' => 'Abuja', 'state' => 'FCT', 'country' => 'Nigeria', 'postal_code' => '900108'],
                    ],
                    'socials' => [],
                    'attributes' => [
                        ['name' => 'Hometown', 'value' => 'Enugu, Nigeria'],
                    ],
                ],
                [
                    'full_name' => 'David Mensah',
                    'nickname' => 'Dave',
                    'photo_url' => '/assets/images/user_5.jpg',
                    'gender' => 'Male',
                    'company' => 'Accra Ventures',
                    'job_title' => 'Managing Partner',
                    'birthday' => '1985-03-07',
                    'bio' => 'Cross-border advisory partner in Accra focused on West African seed startups.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'circle_default',
                    'cadence_days' => null,
                    'is_favorite' => false,
                    'circles' => ['Work'],
                    'tags' => ['Investor', 'Mentor', 'Accra'],
                    'phones' => [
                        ['type' => 'Mobile', 'number' => '+233 24 490 8712', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Work', 'address' => 'david.mensah@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Work', 'street' => '10 Liberation Road, Airport Residential', 'city' => 'Accra', 'state' => 'Greater Accra', 'country' => 'Ghana', 'postal_code' => 'GA-056'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/david-mensah-vc'],
                    ],
                    'attributes' => [
                        ['name' => 'Favorite Coffee', 'value' => 'Double espresso'],
                    ],
                ],
                [
                    'full_name' => 'Sarah Jenkins',
                    'nickname' => 'Sarah',
                    'photo_url' => '/assets/images/user_6.jpg',
                    'gender' => 'Female',
                    'company' => 'TechHub London',
                    'job_title' => 'Community Director',
                    'birthday' => '1993-11-19',
                    'bio' => 'Introduced at London Tech Week. Runs founder roundtables and demo evenings.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'circle_default',
                    'cadence_days' => null,
                    'is_favorite' => false,
                    'circles' => ['Community', 'Work'],
                    'tags' => ['London', 'Tech'],
                    'phones' => [
                        ['type' => 'Mobile', 'number' => '+44 7700 900891', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Work', 'address' => 'sarah.jenkins@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Work', 'street' => '20 Rivington Street, Shoreditch', 'city' => 'London', 'state' => 'Greater London', 'country' => 'UK', 'postal_code' => 'EC2A 3DU'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/sarah-jenkins-uk'],
                        ['platform' => 'X', 'url' => 'https://x.com/sarahj_tech'],
                    ],
                    'attributes' => [
                        ['name' => 'Alma Mater', 'value' => 'Imperial College London'],
                    ],
                ],
                [
                    'full_name' => 'Kemi Adeyemi',
                    'nickname' => 'Kemi',
                    'photo_url' => '/assets/images/user_7.jpg',
                    'gender' => 'Female',
                    'company' => 'MonieLabs',
                    'job_title' => 'UX Researcher',
                    'birthday' => '1994-07-30',
                    'bio' => 'University friend and alumni meetup organizer in London.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'custom',
                    'cadence_days' => 45,
                    'is_favorite' => false,
                    'circles' => ['Close Friends'],
                    'tags' => ['College', 'London', 'Tech'],
                    'phones' => [
                        ['type' => 'WhatsApp', 'number' => '+44 7700 900325', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Personal', 'address' => 'kemi.adeyemi@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Home', 'street' => '45 Clapham High Street', 'city' => 'London', 'state' => 'Greater London', 'country' => 'UK', 'postal_code' => 'SW4 7TS'],
                    ],
                    'socials' => [
                        ['platform' => 'Instagram', 'url' => 'https://instagram.com/kemi.ux'],
                    ],
                    'attributes' => [
                        ['name' => 'Favorite Coffee', 'value' => 'Matcha latte'],
                    ],
                ],
                [
                    'full_name' => 'Emeka Obi',
                    'nickname' => 'Emeka',
                    'photo_url' => '/assets/images/user_8.jpg',
                    'gender' => 'Male',
                    'company' => 'Obi & Associates',
                    'job_title' => 'Principal Counsel',
                    'birthday' => '1982-01-25',
                    'bio' => 'Corporate attorney handling commercial filings and cross-border governance.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'circle_default',
                    'cadence_days' => null,
                    'is_favorite' => false,
                    'circles' => ['Acquaintances', 'Community'],
                    'tags' => ['Mentor'],
                    'phones' => [
                        ['type' => 'Work', 'number' => '+234 805 331 0944', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Work', 'address' => 'emeka.obi@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Work', 'street' => '52 Mississippi Street, Maitama', 'city' => 'Abuja', 'state' => 'FCT', 'country' => 'Nigeria', 'postal_code' => '900271'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/emeka-obi-esq'],
                    ],
                    'attributes' => [
                        ['name' => 'Languages', 'value' => 'English, Igbo'],
                    ],
                ],
                [
                    'full_name' => 'Amina Bello',
                    'nickname' => 'Amina',
                    'photo_url' => null,
                    'gender' => 'Female',
                    'company' => 'Kora Logistics',
                    'job_title' => 'Head of Operations',
                    'birthday' => '1993-02-14',
                    'bio' => 'College debate teammate now leading West Africa last-mile operations.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'circle_default',
                    'cadence_days' => null,
                    'is_favorite' => false,
                    'circles' => ['Work', 'Community'],
                    'tags' => ['Lagos', 'College'],
                    'phones' => [
                        ['type' => 'Mobile', 'number' => '+234 812 554 7710', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Work', 'address' => 'amina.bello@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Home', 'street' => '11 Bourdillon Road, Ikoyi', 'city' => 'Lagos', 'state' => 'Lagos State', 'country' => 'Nigeria', 'postal_code' => '106104'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/amina-bello-ops'],
                    ],
                    'attributes' => [
                        ['name' => 'Alma Mater', 'value' => 'University of Lagos'],
                    ],
                ],
                [
                    'full_name' => 'Kwame Boateng',
                    'nickname' => 'Kwame',
                    'photo_url' => null,
                    'gender' => 'Male',
                    'company' => 'GoldCoast Labs',
                    'job_title' => 'Angel Investor & Advisor',
                    'birthday' => '1984-08-09',
                    'bio' => 'Introduced by David Mensah at an Accra angel syndicate dinner.',
                    'cadence_enabled' => true,
                    'cadence_mode' => 'circle_default',
                    'cadence_days' => null,
                    'is_favorite' => false,
                    'circles' => ['Acquaintances', 'Work'],
                    'tags' => ['Investor', 'Accra', 'VIP'],
                    'phones' => [
                        ['type' => 'Mobile', 'number' => '+233 20 814 3390', 'is_primary' => true],
                    ],
                    'emails' => [
                        ['type' => 'Work', 'address' => 'kwame.boateng@example.com', 'is_primary' => true],
                    ],
                    'addresses' => [
                        ['label' => 'Work', 'street' => '4 Oxford Street, Osu', 'city' => 'Accra', 'state' => 'Greater Accra', 'country' => 'Ghana', 'postal_code' => 'GA-079'],
                    ],
                    'socials' => [
                        ['platform' => 'LinkedIn', 'url' => 'https://linkedin.com/in/kwame-boateng'],
                    ],
                    'attributes' => [
                        ['name' => 'Languages', 'value' => 'English, Twi'],
                    ],
                ],
            ];

            $createdCount = 0;
            $skippedCount = 0;

            foreach ($contactsData as $item) {
                $existing = Contact::query()->where('full_name', $item['full_name'])->first();
                if ($existing !== null) {
                    $skippedCount++;

                    continue;
                }

                $contact = Contact::query()->create([
                    'full_name' => $item['full_name'],
                    'nickname' => $item['nickname'],
                    'photo_url' => $item['photo_url'],
                    'gender' => $item['gender'],
                    'company' => $item['company'],
                    'job_title' => $item['job_title'],
                    'birthday' => $item['birthday'],
                    'anniversary' => $item['anniversary'] ?? null,
                    'bio' => $item['bio'],
                    'cadence_enabled' => $item['cadence_enabled'],
                    'cadence_mode' => $item['cadence_mode'],
                    'cadence_days' => $item['cadence_days'],
                    'is_favorite' => $item['is_favorite'],
                ]);

                foreach ($item['phones'] as $phone) {
                    $contact->phones()->create($phone);
                }

                foreach ($item['emails'] as $email) {
                    $contact->emails()->create($email);
                }

                foreach ($item['addresses'] as $address) {
                    $contact->addresses()->create($address);
                }

                foreach ($item['socials'] as $social) {
                    $contact->socials()->create($social);
                }

                foreach ($item['attributes'] as $attr) {
                    $contact->customAttributes()->create($attr);
                }

                $circleIds = array_values(array_filter(array_map(
                    static fn (string $name): ?int => $circlesByName[$name] ?? null,
                    $item['circles']
                )));
                $contact->circles()->sync($circleIds);

                $tagIds = array_values(array_filter(array_map(
                    static fn (string $name): ?int => $tagsByName[$name] ?? null,
                    $item['tags']
                )));
                $contact->tags()->sync($tagIds);

                $createdCount++;
            }

            $this->command?->info("Sample contacts seeding complete: {$createdCount} created, {$skippedCount} already existed.");
        });
    }
}
