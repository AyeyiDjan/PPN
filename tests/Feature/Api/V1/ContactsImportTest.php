<?php

namespace Tests\Feature\Api\V1;

use App\Models\ApiToken;
use App\Models\Circle;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ContactsImportTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Owner#StrongPassword123';

    private function signInOwner(): string
    {
        User::factory()->create([
            'name' => 'Sylvester Eredire',
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ]);

        return $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@ppn.local',
            'password' => self::STRONG_PASSWORD,
        ])->json('data.token');
    }

    /**
     * @return array<string, string>
     */
    private function extractXlsxEntries(string $binary): array
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'ppn_test_xlsx_');
        $this->assertNotFalse($tmpPath);
        file_put_contents($tmpPath, $binary);

        $zip = new ZipArchive();
        $opened = $zip->open($tmpPath);
        $this->assertTrue($opened === true, 'Generated XLSX must be a valid ZIP archive.');

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false) {
                $entries[$name] = (string) $zip->getFromIndex($i);
            }
        }
        $zip->close();
        @unlink($tmpPath);

        return $entries;
    }

    private function buildXlsxWithRows(string $baseBinary, string $rowsXml): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'ppn_test_fill_');
        $this->assertNotFalse($tmpPath);
        file_put_contents($tmpPath, $baseBinary);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpPath) === true);

        $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $updatedSheet1 = str_replace('</sheetData>', $rowsXml.'</sheetData>', $sheet1);
        $zip->addFromString('xl/worksheets/sheet1.xml', $updatedSheet1);
        $zip->close();

        $filledBinary = (string) file_get_contents($tmpPath);
        @unlink($tmpPath);

        return $filledBinary;
    }

    public function test_import_endpoints_require_unlocked_authentication(): void
    {
        $this->getJson('/api/v1/contacts/import/template')->assertStatus(401);
        $this->postJson('/api/v1/contacts/import')->assertStatus(401);

        $token = $this->signInOwner();
        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/contacts/import/template')
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'SESSION_LOCKED');

        $this->withToken($token)->postJson('/api/v1/contacts/import')
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'SESSION_LOCKED');
    }

    public function test_xlsx_template_embeds_live_database_circles_and_tags_dropdowns_with_none_option(): void
    {
        $token = $this->signInOwner();

        // Empty DB still provides valid (None) dropdown range
        $emptyResp = $this->withToken($token)->get('/api/v1/contacts/import/template?format=xlsx');
        $emptyResp->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $emptyEntries = $this->extractXlsxEntries($emptyResp->getContent());
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $emptyEntries);
        $this->assertArrayHasKey('xl/worksheets/sheet2.xml', $emptyEntries);
        $this->assertStringContainsString('Full Name *', $emptyEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Options!$A$2:$A$2', $emptyEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Options!$B$2:$B$2', $emptyEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('(None)', $emptyEntries['xl/worksheets/sheet2.xml']);

        // Seed Circles and Tags
        Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'color' => '#072F1F', 'sort_order' => 1]);
        Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E', 'sort_order' => 2]);
        Tag::query()->create(['name' => 'Investor', 'slug' => 'investor', 'color' => '#072F1F']);

        $firstResp = $this->withToken($token)->get('/api/v1/contacts/import/template?format=xlsx');
        $firstResp->assertOk();
        $firstEntries = $this->extractXlsxEntries($firstResp->getContent());

        $this->assertStringContainsString('allowBlank="1"', $firstEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Options!$A$2:$A$4', $firstEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Options!$B$2:$B$3', $firstEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Family', $firstEntries['xl/worksheets/sheet2.xml']);
        $this->assertStringContainsString('Work', $firstEntries['xl/worksheets/sheet2.xml']);
        $this->assertStringContainsString('Investor', $firstEntries['xl/worksheets/sheet2.xml']);

        // Add another Circle & Tag and verify live update on next download
        Circle::query()->create(['name' => 'Advisory', 'slug' => 'advisory', 'color' => '#0EA5E9', 'sort_order' => 3]);
        Tag::query()->create(['name' => 'London', 'slug' => 'london', 'color' => '#3B82F6']);

        $secondResp = $this->withToken($token)->get('/api/v1/contacts/import/template?format=xlsx');
        $secondResp->assertOk();
        $secondEntries = $this->extractXlsxEntries($secondResp->getContent());

        $this->assertStringContainsString('Options!$A$2:$A$5', $secondEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Options!$B$2:$B$4', $secondEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Advisory', $secondEntries['xl/worksheets/sheet2.xml']);
        $this->assertStringContainsString('London', $secondEntries['xl/worksheets/sheet2.xml']);
    }

    public function test_csv_template_includes_required_markers_and_live_circles_and_tags(): void
    {
        $token = $this->signInOwner();

        Circle::query()->create(['name' => 'Close Friends', 'slug' => 'close-friends', 'color' => '#B4F105']);
        Tag::query()->create(['name' => 'Mentor', 'slug' => 'mentor', 'color' => '#22C55E']);

        $resp = $this->withToken($token)->get('/api/v1/contacts/import/template?format=csv');
        $resp->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $resp->headers->get('Content-Type'));

        $csv = $resp->getContent();
        $this->assertStringContainsString('Full Name *', $csv);
        $this->assertStringContainsString('Close Friends', $csv);
        $this->assertStringContainsString('Mentor', $csv);
        $this->assertStringContainsString('(None)', $csv);
    }

    public function test_batch_import_from_xlsx_imports_contacts_handles_none_and_skips_guidance_row(): void
    {
        $token = $this->signInOwner();

        Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'color' => '#072F1F', 'cadence_days' => 14]);
        Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E', 'cadence_days' => 60]);
        Tag::query()->create(['name' => 'Investor', 'slug' => 'investor', 'color' => '#072F1F']);
        Tag::query()->create(['name' => 'Lagos', 'slug' => 'lagos', 'color' => '#F97316']);

        $templateBinary = $this->withToken($token)->get('/api/v1/contacts/import/template?format=xlsx')->getContent();

        // Row 3: Full contact with Circle, Tag, and Excel serial birthday (33943 => 1992-12-05)
        // Row 4: Explicit (None) for Circle & Tag
        // Row 5: Comma-separated multiple Circles & Tags (including a new tag)
        $rowsXml = ''
            .'<row r="3">'
            .'<c r="A3" t="inlineStr"><is><t>Adaeze Okafor</t></is></c>'
            .'<c r="B3" t="inlineStr"><is><t>Ada</t></is></c>'
            .'<c r="C3" t="inlineStr"><is><t>Work</t></is></c>'
            .'<c r="D3" t="inlineStr"><is><t>Investor</t></is></c>'
            .'<c r="E3" t="inlineStr"><is><t>+234 803 412 8890</t></is></c>'
            .'<c r="F3" t="inlineStr"><is><t>Mobile</t></is></c>'
            .'<c r="G3" t="inlineStr"><is><t>adaeze@example.com</t></is></c>'
            .'<c r="H3" t="inlineStr"><is><t>Work</t></is></c>'
            .'<c r="I3" t="inlineStr"><is><t>Paystack Partners</t></is></c>'
            .'<c r="L3"><v>33943</v></c>'
            .'<c r="V3" t="inlineStr"><is><t>Yes</t></is></c>'
            .'</row>'
            .'<row r="4">'
            .'<c r="A4" t="inlineStr"><is><t>Chidi Nwosu</t></is></c>'
            .'<c r="C4" t="inlineStr"><is><t>(None)</t></is></c>'
            .'<c r="D4" t="inlineStr"><is><t>(None)</t></is></c>'
            .'<c r="K4" t="inlineStr"><is><t>(None)</t></is></c>'
            .'</row>'
            .'<row r="5">'
            .'<c r="A5" t="inlineStr"><is><t>Tunde Bakare</t></is></c>'
            .'<c r="C5" t="inlineStr"><is><t>Family, Work</t></is></c>'
            .'<c r="D5" t="inlineStr"><is><t>Lagos, Founder</t></is></c>'
            .'<c r="U5"><v>21</v></c>'
            .'</row>';

        $filledBinary = $this->buildXlsxWithRows($templateBinary, $rowsXml);
        $upload = UploadedFile::fake()->createWithContent('ppn-contacts-filled.xlsx', $filledBinary);

        $resp = $this->withToken($token)->post('/api/v1/contacts/import', [
            'import_file' => $upload,
        ]);

        $resp->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.imported_count', 3)
            ->assertJsonPath('data.failed_count', 0)
            ->assertJsonPath('data.total_rows', 3);

        $this->assertDatabaseCount('contacts', 3);

        $ada = Contact::query()->where('full_name', 'Adaeze Okafor')->with(['circles', 'tags', 'phones', 'emails'])->firstOrFail();
        $this->assertTrue($ada->is_favorite);
        $this->assertSame('1992-12-05', $ada->birthday?->format('Y-m-d'));
        $this->assertSame(['Work'], $ada->circles->pluck('name')->all());
        $this->assertSame(['Investor'], $ada->tags->pluck('name')->all());
        $this->assertSame('+234 803 412 8890', $ada->phones->first()?->number);
        $this->assertSame('adaeze@example.com', $ada->emails->first()?->address);

        $chidi = Contact::query()->where('full_name', 'Chidi Nwosu')->with(['circles', 'tags'])->firstOrFail();
        $this->assertCount(0, $chidi->circles);
        $this->assertCount(0, $chidi->tags);
        $this->assertNull($chidi->gender);

        $tunde = Contact::query()->where('full_name', 'Tunde Bakare')->with(['circles', 'tags'])->firstOrFail();
        $this->assertSame(['Family', 'Work'], $tunde->circles->pluck('name')->sort()->values()->all());
        $this->assertSame(['Founder', 'Lagos'], $tunde->tags->pluck('name')->sort()->values()->all());
        $this->assertSame(21, $tunde->cadence_days);
    }

    public function test_batch_import_from_csv_supports_defaults_explicit_none_duplicates_and_row_errors(): void
    {
        $token = $this->signInOwner();

        $defaultCircle = Circle::query()->create(['name' => 'Community', 'slug' => 'community', 'color' => '#F97316', 'cadence_days' => 90]);
        $defaultTag = Tag::query()->create(['name' => 'VIP', 'slug' => 'vip', 'color' => '#B4F105']);

        $existing = Contact::query()->create([
            'full_name' => 'Sarah Jenkins',
            'company' => 'Old Co',
        ]);
        $existing->emails()->create([
            'type' => 'Work',
            'address' => 'sarah@example.com',
            'is_primary' => true,
        ]);

        $csv = "\xEF\xBB\xBF"
            ."Full Name *,Nickname,Circle,Tag,Phone Number,Phone Type,Email Address,Email Type,Company,Job Title,Gender,Birthday,Anniversary,Street,City,State,Country,Postal Code,LinkedIn URL,Website URL,Cadence Days,Favorite,Bio / Notes\n"
            ."REQUIRED — Full name (e.g. Adaeze Okafor),Optional,Optional,Optional,e.g.,Mobile,e.g.,Personal,Org,Role,Select,YYYY-MM-DD,YYYY-MM-DD,Street,City,State,Country,ZIP,https://,https://,Days,Yes or No,Notes\n"
            // Row 3: Blank Circle/Tag => inherits default_circle_id & default_tag_id
            ."Kemi Adeyemi,Kemi,,,+44 7700 900325,WhatsApp,kemi@example.com,Personal,MonieLabs,UX Researcher,Female,1994-07-30,,,,,,,,https://kemi.example,45,Yes,University friend\n"
            // Row 4: Explicit (None) Circle/Tag => does NOT inherit defaults
            ."Emeka Obi,,(None),(None),,,emeka@example.com,Work,Obi & Associates,,,,,,,,,,,,,,,,\n"
            // Row 5: Duplicate matching existing Sarah Jenkins (skipped in skip mode)
            ."Sarah Jenkins,,,,,,sarah@example.com,Work,TechHub London,,,,,,,,,,,,,,,,\n"
            // Row 6: Missing Full Name => row error
            .",NoName,,VIP,,,,,,,,,,,,,,,,,,,\n"
            // Row 7: Invalid Email => row error
            ."Bad Email Person,,,,,,not-an-email,,,,,,,,,,,,,,,,\n"
            // Row 8: Unknown Circle => row error
            ."Bad Circle Person,,NonExistentCircle,,,,,,,,,,,,,,,,,,,,\n";

        $upload = UploadedFile::fake()->createWithContent('contacts.csv', $csv);

        $resp = $this->withToken($token)->post('/api/v1/contacts/import', [
            'import_file' => $upload,
            'default_circle_id' => $defaultCircle->id,
            'default_tag_id' => $defaultTag->id,
            'duplicate_mode' => 'skip',
        ]);

        $resp->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.imported_count', 2)
            ->assertJsonPath('data.skipped_count', 1)
            ->assertJsonPath('data.failed_count', 3)
            ->assertJsonPath('data.total_rows', 6)
            ->assertJsonCount(3, 'data.errors')
            ->assertJsonPath('data.errors.0.row', 6)
            ->assertJsonPath('data.errors.1.row', 7)
            ->assertJsonPath('data.errors.2.row', 8);

        $kemi = Contact::query()->where('full_name', 'Kemi Adeyemi')->with(['circles', 'tags'])->firstOrFail();
        $this->assertSame(['Community'], $kemi->circles->pluck('name')->all());
        $this->assertSame(['VIP'], $kemi->tags->pluck('name')->all());

        $emeka = Contact::query()->where('full_name', 'Emeka Obi')->with(['circles', 'tags'])->firstOrFail();
        $this->assertCount(0, $emeka->circles);
        $this->assertCount(0, $emeka->tags);

        // Sarah was skipped, so company remained Old Co
        $this->assertSame('Old Co', $existing->fresh()->company);

        // Re-import Sarah with duplicate_mode=update
        $updateCsv = "Full Name *,Email Address,Company\nSarah Jenkins,sarah@example.com,TechHub London\n";
        $updateUpload = UploadedFile::fake()->createWithContent('update.csv', $updateCsv);

        $this->withToken($token)->post('/api/v1/contacts/import', [
            'import_file' => $updateUpload,
            'duplicate_mode' => 'update',
        ])->assertOk()
            ->assertJsonPath('data.updated_count', 1)
            ->assertJsonPath('data.imported_count', 0);

        $this->assertSame('TechHub London', $existing->fresh()->company);
    }

    public function test_batch_import_from_vcf_imports_multiple_vcards_with_relations_and_apple_google_formats(): void
    {
        $token = $this->signInOwner();

        Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E', 'cadence_days' => 60]);
        Tag::query()->create(['name' => 'Investor', 'slug' => 'investor', 'color' => '#072F1F']);

        $vcf = <<<'VCF'
BEGIN:VCARD
VERSION:3.0
FN:Adaeze Okafor
N:Okafor;Adaeze;;;
NICKNAME:Ada
ORG:Paystack Partners;Product
TITLE:Product Lead
TEL;TYPE=CELL;TYPE=PREF:+234 803 412 8890
TEL;TYPE=WORK:+234 809 000 1111
TEL;TYPE=WHATSAPP:+234 803 412 8890
item1.EMAIL;TYPE=INTERNET:ada@paystackpartners.example
item1.X-ABLabel:_$!<Work>!$_
EMAIL;TYPE=HOME;TYPE=PREF:adaeze.okafor@example.com
ADR;TYPE=HOME:;;14 Adeola Odeku Street;Lagos;Lagos State;101241;Nigeria
BDAY:19921205
ANNIVERSARY:2020-08-14
URL:https://linkedin.com/in/adaeze-okafor
URL:https://adaeze.dev
CATEGORIES:Work,Investor,Lagos
NOTE:Met at Lagos Founders Dinner.\nVery helpful with introductions.
PHOTO;ENCODING=b;TYPE=JPEG:/9j/4AAQSkZJRgABAQAAAQABAAD/
 2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAx
NDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAA
AAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==
END:VCARD
BEGIN:VCARD
VERSION:2.1
N:Nwosu;Chidi;;;
GENDER:M
BDAY:--0418
NOTE;ENCODING=QUOTED-PRINTABLE:Family cousin in London.=0A=
Loves architecture.
TEL;HOME:+44 7700 900412
END:VCARD
BEGIN:VCARD
VERSION:3.0
EMAIL:orphan@example.com
END:VCARD
BEGIN:VCARD
VERSION:3.0
TEL;TYPE=CELL:+234 800 555 0199
END:VCARD
BEGIN:VCARD
VERSION:3.0
END:VCARD
BEGIN:VCARD
VERSION:3.0
FN:Bad Email
EMAIL:not-an-email
END:VCARD
VCF;

        $upload = UploadedFile::fake()->createWithContent('apple-contacts.vcf', $vcf);

        $resp = $this->withToken($token)->post('/api/v1/contacts/import', [
            'import_file' => $upload,
        ]);

        $resp->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.imported_count', 4)
            ->assertJsonPath('data.failed_count', 1)
            ->assertJsonPath('data.total_rows', 5)
            ->assertJsonCount(1, 'data.errors')
            ->assertJsonPath('data.errors.0.row', 6);

        $ada = Contact::query()->where('full_name', 'Adaeze Okafor')
            ->with(['phones', 'emails', 'addresses', 'socials', 'circles', 'tags'])
            ->firstOrFail();

        $this->assertSame('Ada', $ada->nickname);
        $this->assertSame('Paystack Partners', $ada->company);
        $this->assertSame('Product Lead', $ada->job_title);
        $this->assertSame('1992-12-05', $ada->birthday?->format('Y-m-d'));
        $this->assertSame('2020-08-14', $ada->anniversary?->format('Y-m-d'));
        $this->assertSame("Met at Lagos Founders Dinner.\nVery helpful with introductions.", $ada->bio);
        $this->assertCount(3, $ada->phones);
        $this->assertCount(2, $ada->emails);
        $this->assertSame('Work', $ada->emails->firstWhere('address', 'ada@paystackpartners.example')?->type);
        $this->assertCount(1, $ada->addresses);
        $this->assertSame('Lagos', $ada->addresses->first()?->city);
        $this->assertCount(2, $ada->socials);
        $this->assertSame(['Work'], $ada->circles->pluck('name')->all());
        $this->assertSame(['Investor', 'Lagos'], $ada->tags->pluck('name')->sort()->values()->all());

        $chidi = Contact::query()->where('full_name', 'Chidi Nwosu')->with(['phones'])->firstOrFail();
        $this->assertSame('Male', $chidi->gender);
        $this->assertNull($chidi->birthday);
        $this->assertSame("Family cousin in London.\nLoves architecture.", $chidi->bio);
        $this->assertSame('+44 7700 900412', $chidi->phones->first()?->number);

        $orphanEmailContact = Contact::query()->where('full_name', 'orphan@example.com')->with(['emails'])->firstOrFail();
        $this->assertSame('orphan@example.com', $orphanEmailContact->emails->first()?->address);

        $phoneOnlyContact = Contact::query()->where('full_name', '+234 800 555 0199')->with(['phones'])->firstOrFail();
        $this->assertSame('+234 800 555 0199', $phoneOnlyContact->phones->first()?->number);
    }

    public function test_vcf_import_supports_batches_larger_than_1000_contacts(): void
    {
        Storage::fake('local');
        $token = $this->signInOwner();

        $cards = [];
        for ($i = 1; $i <= 1200; $i++) {
            if ($i % 5 === 0) {
                $cards[] = "BEGIN:VCARD\nVERSION:3.0\nTEL;TYPE=CELL:+23480000".str_pad((string) $i, 4, '0', STR_PAD_LEFT)."\nEND:VCARD";
            } else {
                $cards[] = "BEGIN:VCARD\nVERSION:3.0\nFN:Contact {$i}\nTEL;TYPE=CELL:+23480100".str_pad((string) $i, 4, '0', STR_PAD_LEFT)."\nEND:VCARD";
            }
        }
        $vcf = implode("\n", $cards)."\n";

        $prepare = $this->withToken($token)->post('/api/v1/contacts/import/prepare', [
            'import_file' => UploadedFile::fake()->createWithContent('large-contacts.vcf', $vcf),
        ]);

        $prepare->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total_rows', 1200)
            ->assertJsonPath('data.valid_count', 1200)
            ->assertJsonPath('data.failed_count', 0);

        $batchId = $prepare->json('data.batch_id');
        $this->assertNotEmpty($batchId);

        $this->withToken($token)->postJson("/api/v1/contacts/import/batches/{$batchId}/chunk", [
            'offset' => 0,
            'limit' => 100,
        ])->assertOk()
            ->assertJsonPath('data.processed_in_chunk', 100)
            ->assertJsonPath('data.imported_count', 100)
            ->assertJsonPath('data.done', false);
    }

    public function test_vcf_import_supports_default_circle_tag_and_duplicate_modes(): void
    {
        $token = $this->signInOwner();

        $circle = Circle::query()->create(['name' => 'Close Friends', 'slug' => 'close-friends', 'color' => '#B4F105']);
        $tag = Tag::query()->create(['name' => 'London', 'slug' => 'london', 'color' => '#0EA5E9']);

        $existing = Contact::query()->create([
            'full_name' => 'Kemi Adeyemi',
            'company' => 'Old Studio',
            'bio' => 'Original bio',
        ]);
        $existing->emails()->create([
            'type' => 'Personal',
            'address' => 'kemi@example.com',
            'is_primary' => true,
        ]);

        $vcf = <<<'VCF'
BEGIN:VCARD
VERSION:3.0
FN:Tunde Bakare
TEL;TYPE=CELL:+234 809 112 4501
END:VCARD
BEGIN:VCARD
VERSION:3.0
FN:Kemi Adeyemi
ORG:MonieLabs
EMAIL;TYPE=PERSONAL:kemi@example.com
END:VCARD
VCF;

        $skipResp = $this->withToken($token)->post('/api/v1/contacts/import', [
            'import_file' => UploadedFile::fake()->createWithContent('contacts.vcf', $vcf),
            'default_circle_id' => $circle->id,
            'default_tag_id' => $tag->id,
            'duplicate_mode' => 'skip',
        ]);

        $skipResp->assertStatus(201)
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonPath('data.skipped_count', 1);

        $tunde = Contact::query()->where('full_name', 'Tunde Bakare')->with(['circles', 'tags'])->firstOrFail();
        $this->assertSame(['Close Friends'], $tunde->circles->pluck('name')->all());
        $this->assertSame(['London'], $tunde->tags->pluck('name')->all());
        $this->assertSame('Old Studio', $existing->fresh()->company);

        // Update mode updates Kemi's company without wiping existing bio
        $updateVcf = <<<'VCF'
BEGIN:VCARD
VERSION:3.0
FN:Kemi Adeyemi
ORG:MonieLabs
EMAIL;TYPE=PERSONAL:kemi@example.com
END:VCARD
VCF;

        $this->withToken($token)->post('/api/v1/contacts/import', [
            'import_file' => UploadedFile::fake()->createWithContent('kemi.vcf', $updateVcf),
            'duplicate_mode' => 'update',
        ])->assertOk()
            ->assertJsonPath('data.updated_count', 1)
            ->assertJsonPath('data.imported_count', 0);

        $freshKemi = $existing->fresh();
        $this->assertSame('MonieLabs', $freshKemi->company);
        $this->assertSame('Original bio', $freshKemi->bio);
    }

    public function test_chunked_batch_import_reports_incremental_progress_and_cleans_up_batch(): void
    {
        Storage::fake('local');
        $token = $this->signInOwner();

        $csv = "Full Name *,Email Address\n"
            ."Contact One,one@example.com\n"
            ."Contact Two,two@example.com\n"
            ."Contact Three,three@example.com\n"
            ."Invalid Email,not-an-email\n"
            ."Contact Five,five@example.com\n";

        $prepare = $this->withToken($token)->post('/api/v1/contacts/import/prepare', [
            'import_file' => UploadedFile::fake()->createWithContent('chunked.csv', $csv),
        ]);

        $prepare->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total_rows', 5)
            ->assertJsonPath('data.valid_count', 4)
            ->assertJsonPath('data.failed_count', 1);

        $batchId = $prepare->json('data.batch_id');
        $this->assertNotEmpty($batchId);
        Storage::disk('local')->assertExists("imports/{$batchId}.enc");

        // Chunk 1: offset 0, limit 2
        $this->withToken($token)->postJson("/api/v1/contacts/import/batches/{$batchId}/chunk", [
            'offset' => 0,
            'limit' => 2,
        ])->assertOk()
            ->assertJsonPath('data.processed_total', 2)
            ->assertJsonPath('data.total_rows', 5)
            ->assertJsonPath('data.imported_count', 2)
            ->assertJsonPath('data.failed_count', 0)
            ->assertJsonPath('data.done', false);

        // Chunk 2: offset 2, limit 2 (includes 1 valid + 1 invalid)
        $this->withToken($token)->postJson("/api/v1/contacts/import/batches/{$batchId}/chunk", [
            'offset' => 2,
            'limit' => 2,
        ])->assertOk()
            ->assertJsonPath('data.processed_total', 4)
            ->assertJsonPath('data.total_rows', 5)
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonPath('data.failed_count', 1)
            ->assertJsonCount(1, 'data.errors')
            ->assertJsonPath('data.done', false);

        // Chunk 3: offset 4, limit 2 (final item)
        $this->withToken($token)->postJson("/api/v1/contacts/import/batches/{$batchId}/chunk", [
            'offset' => 4,
            'limit' => 2,
        ])->assertOk()
            ->assertJsonPath('data.processed_total', 5)
            ->assertJsonPath('data.total_rows', 5)
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonPath('data.failed_count', 0)
            ->assertJsonPath('data.done', true);

        $this->assertDatabaseCount('contacts', 4);
        Storage::disk('local')->assertMissing("imports/{$batchId}.enc");

        // Batch no longer exists after completion
        $this->withToken($token)->postJson("/api/v1/contacts/import/batches/{$batchId}/chunk", [
            'offset' => 5,
            'limit' => 2,
        ])->assertStatus(404);
    }

    public function test_chunked_batch_import_can_be_cancelled_mid_upload(): void
    {
        Storage::fake('local');
        $token = $this->signInOwner();

        $vcf = <<<'VCF'
BEGIN:VCARD
VERSION:3.0
FN:First Person
END:VCARD
BEGIN:VCARD
VERSION:3.0
FN:Second Person
END:VCARD
BEGIN:VCARD
VERSION:3.0
FN:Third Person
END:VCARD
BEGIN:VCARD
VERSION:3.0
FN:Fourth Person
END:VCARD
VCF;

        $prepare = $this->withToken($token)->post('/api/v1/contacts/import/prepare', [
            'import_file' => UploadedFile::fake()->createWithContent('four.vcf', $vcf),
        ]);

        $prepare->assertOk()->assertJsonPath('data.total_rows', 4);
        $batchId = $prepare->json('data.batch_id');

        // Process only 1 contact
        $this->withToken($token)->postJson("/api/v1/contacts/import/batches/{$batchId}/chunk", [
            'offset' => 0,
            'limit' => 1,
        ])->assertOk()
            ->assertJsonPath('data.processed_total', 1)
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonPath('data.done', false);

        // Cancel remaining contacts
        $this->withToken($token)->deleteJson("/api/v1/contacts/import/batches/{$batchId}")
            ->assertOk()
            ->assertJsonPath('data.cancelled', true);

        $this->assertDatabaseCount('contacts', 1);
        $this->assertDatabaseHas('contacts', ['full_name' => 'First Person']);
        Storage::disk('local')->assertMissing("imports/{$batchId}.enc");

        // Subsequent chunk request is rejected with 404
        $this->withToken($token)->postJson("/api/v1/contacts/import/batches/{$batchId}/chunk", [
            'offset' => 1,
            'limit' => 1,
        ])->assertStatus(404);
    }

    public function test_export_endpoint_requires_unlocked_authentication_and_validates_format(): void
    {
        $this->getJson('/api/v1/contacts/export?format=csv')->assertStatus(401);

        $token = $this->signInOwner();

        $this->withToken($token)->getJson('/api/v1/contacts/export?format=xml')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'INVALID_EXPORT_FORMAT');

        $this->withToken($token)->postJson('/api/v1/auth/lock')->assertOk();

        $this->withToken($token)->getJson('/api/v1/contacts/export?format=csv')
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'SESSION_LOCKED');
    }

    public function test_owner_can_export_contacts_to_csv_with_filters_and_formula_neutralization(): void
    {
        $token = $this->signInOwner();

        $work = Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E', 'cadence_days' => 60]);
        $family = Circle::query()->create(['name' => 'Family', 'slug' => 'family', 'color' => '#072F1F', 'cadence_days' => 14]);
        $investor = Tag::query()->create(['name' => 'Investor', 'slug' => 'investor', 'color' => '#072F1F']);

        $ada = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'nickname' => 'Ada',
            'company' => '=CMD|calc',
            'job_title' => 'Product Lead',
            'birthday' => '1992-12-05',
            'is_favorite' => true,
            'bio' => 'Met in Lagos.',
        ]);
        $ada->phones()->create(['type' => 'Mobile', 'number' => '+234 803 412 8890', 'is_primary' => true]);
        $ada->emails()->create(['type' => 'Work', 'address' => 'ada@example.com', 'is_primary' => true]);
        $ada->addresses()->create(['label' => 'Home', 'city' => 'Lagos', 'country' => 'Nigeria']);
        $ada->socials()->create(['platform' => 'linkedin', 'url' => 'https://linkedin.com/in/adaeze']);
        $ada->circles()->sync([$work->id]);
        $ada->tags()->sync([$investor->id]);

        $chidi = Contact::query()->create(['full_name' => 'Chidi Nwosu']);
        $chidi->circles()->sync([$family->id]);

        $resp = $this->withToken($token)->get('/api/v1/contacts/export?format=csv');
        $resp->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $resp->headers->get('Content-Type'));
        $this->assertStringContainsString('ppn-contacts-', (string) $resp->headers->get('Content-Disposition'));

        $csv = $resp->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"Full Name",Nickname,Circle,Tag', $csv);
        $this->assertStringContainsString('Adaeze Okafor', $csv);
        $this->assertStringContainsString('Chidi Nwosu', $csv);
        $this->assertStringContainsString("'=CMD|calc", $csv);
        $this->assertStringContainsString('+234 803 412 8890', $csv);
        $this->assertStringNotContainsString("'+234 803 412 8890", $csv);

        // Circle filter exports only matching contacts
        $filteredResp = $this->withToken($token)->get('/api/v1/contacts/export?format=csv&circle_id='.$work->id);
        $filteredResp->assertOk();
        $filteredCsv = $filteredResp->getContent();
        $this->assertStringContainsString('Adaeze Okafor', $filteredCsv);
        $this->assertStringNotContainsString('Chidi Nwosu', $filteredCsv);
    }

    public function test_owner_can_export_contacts_to_vcf_and_round_trip_import(): void
    {
        $token = $this->signInOwner();

        $work = Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E', 'cadence_days' => 60]);
        $lagos = Tag::query()->create(['name' => 'Lagos', 'slug' => 'lagos', 'color' => '#F97316']);

        $ada = Contact::query()->create([
            'full_name' => 'Adaeze Okafor',
            'nickname' => 'Ada',
            'gender' => 'Female',
            'company' => 'Paystack Partners',
            'job_title' => 'Product Lead',
            'birthday' => '1992-12-05',
            'anniversary' => '2020-08-14',
            'bio' => "Line one\nLine two, with comma; and semi",
        ]);
        $ada->phones()->create(['type' => 'Mobile', 'number' => '+234 803 412 8890', 'is_primary' => true]);
        $ada->phones()->create(['type' => 'WhatsApp', 'number' => '+234 809 111 2222', 'is_primary' => false]);
        $ada->emails()->create(['type' => 'Personal', 'address' => 'ada@example.com', 'is_primary' => true]);
        $ada->emails()->create(['type' => 'Work', 'address' => 'ada@work.example', 'is_primary' => false]);
        $ada->addresses()->create(['label' => 'Home', 'street' => '14 Adeola Odeku', 'city' => 'Lagos', 'country' => 'Nigeria']);
        $ada->socials()->create(['platform' => 'linkedin', 'url' => 'https://linkedin.com/in/adaeze']);
        $ada->socials()->create(['platform' => 'website', 'url' => 'https://adaeze.dev']);
        $ada->circles()->sync([$work->id]);
        $ada->tags()->sync([$lagos->id]);

        $resp = $this->withToken($token)->get('/api/v1/contacts/export?format=vcf');
        $resp->assertOk();
        $this->assertStringStartsWith('text/vcard', (string) $resp->headers->get('Content-Type'));
        $this->assertStringContainsString('ppn-contacts-', (string) $resp->headers->get('Content-Disposition'));

        $vcf = $resp->getContent();
        $this->assertStringContainsString('BEGIN:VCARD', $vcf);
        $this->assertStringContainsString('FN:Adaeze Okafor', $vcf);
        $this->assertStringContainsString('N:Okafor;Adaeze;;;', $vcf);
        $this->assertStringContainsString('CATEGORIES:Work,Lagos', $vcf);
        $this->assertStringContainsString('END:VCARD', $vcf);

        // Delete contact and round-trip re-import from exported VCF
        $ada->delete();
        $this->assertDatabaseCount('contacts', 0);

        $reimport = $this->withToken($token)->post('/api/v1/contacts/import', [
            'import_file' => UploadedFile::fake()->createWithContent('exported.vcf', $vcf),
        ]);

        $reimport->assertStatus(201)
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonPath('data.failed_count', 0);

        $restored = Contact::query()->where('full_name', 'Adaeze Okafor')
            ->with(['phones', 'emails', 'addresses', 'socials', 'circles', 'tags'])
            ->firstOrFail();

        $this->assertSame('Ada', $restored->nickname);
        $this->assertSame('Female', $restored->gender);
        $this->assertSame('Paystack Partners', $restored->company);
        $this->assertSame('1992-12-05', $restored->birthday?->format('Y-m-d'));
        $this->assertSame('2020-08-14', $restored->anniversary?->format('Y-m-d'));
        $this->assertSame("Line one\nLine two, with comma; and semi", $restored->bio);
        $this->assertCount(2, $restored->phones);
        $this->assertCount(2, $restored->emails);
        $this->assertCount(1, $restored->addresses);
        $this->assertCount(2, $restored->socials);
        $this->assertSame(['Work'], $restored->circles->pluck('name')->all());
        $this->assertSame(['Lagos'], $restored->tags->pluck('name')->all());
    }

    public function test_contacts_page_renders_import_template_download_and_upload_controls(): void
    {
        $token = $this->signInOwner();

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/contacts')
            ->assertOk()
            ->assertSee('id="contacts-export-btn"', false)
            ->assertSee('data-export-contacts="csv"', false)
            ->assertSee('data-export-contacts="vcf"', false)
            ->assertSee('id="import-contacts-form"', false)
            ->assertSee('data-prepare-endpoint="/api/v1/contacts/import/prepare"', false)
            ->assertSee('id="import-download-xlsx"', false)
            ->assertSee('id="import-download-csv"', false)
            ->assertSee('id="import-loading-panel"', false)
            ->assertSee('id="import-progress-text"', false)
            ->assertSee('id="import-progress-percent"', false)
            ->assertSee('id="import-progress-bar"', false)
            ->assertSee('id="import-cancel-btn"', false)
            ->assertDontSee('id="import-template-meta"', false)
            ->assertSee('id="import-default-circle"', false)
            ->assertSee('id="import-default-tag"', false)
            ->assertSee('id="import-vcf-preview"', false)
            ->assertSee('id="import-preview-tbody"', false)
            ->assertSee('.xlsx,.csv,.vcf', false)
            ->assertSee('/api/v1/contacts/import/template?format=xlsx', false);

        $this->withUnencryptedCookie(ApiToken::COOKIE_NAME, $token)
            ->get('/data')
            ->assertOk()
            ->assertSee('id="data-export-page"', false)
            ->assertSee('id="data-export-table"', false)
            ->assertSee('id="data-export-selected-csv"', false)
            ->assertSee('id="data-export-selected-vcf"', false)
            ->assertSee('id="data-select-page-checkbox"', false)
            ->assertSee('/api/v1/contacts/export?format=csv', false)
            ->assertSee('/api/v1/contacts/export?format=vcf', false);
    }

    public function test_owner_can_export_selected_contact_ids_via_get_and_post_in_csv_and_vcf(): void
    {
        $token = $this->signInOwner();

        $ada = Contact::query()->create(['full_name' => 'Adaeze Okafor']);
        $chidi = Contact::query()->create(['full_name' => 'Chidi Nwosu']);
        $tunde = Contact::query()->create(['full_name' => 'Tunde Bakare']);

        // GET with comma-separated contact_ids exports only Ada and Tunde
        $csvResp = $this->withToken($token)->get('/api/v1/contacts/export?format=csv&contact_ids='.$ada->id.','.$tunde->id);
        $csvResp->assertOk();
        $csv = $csvResp->getContent();
        $this->assertStringContainsString('Adaeze Okafor', $csv);
        $this->assertStringContainsString('Tunde Bakare', $csv);
        $this->assertStringNotContainsString('Chidi Nwosu', $csv);

        // POST JSON with contact_ids array exports only Chidi as VCF
        $vcfResp = $this->withToken($token)->postJson('/api/v1/contacts/export', [
            'format' => 'vcf',
            'contact_ids' => [$chidi->id],
        ]);
        $vcfResp->assertOk();
        $this->assertStringStartsWith('text/vcard', (string) $vcfResp->headers->get('Content-Type'));
        $vcf = $vcfResp->getContent();
        $this->assertStringContainsString('FN:Chidi Nwosu', $vcf);
        $this->assertStringNotContainsString('Adaeze Okafor', $vcf);
        $this->assertStringNotContainsString('Tunde Bakare', $vcf);

        // POST JSON with exclude_contact_ids exports all except excluded contacts
        $excludeResp = $this->withToken($token)->postJson('/api/v1/contacts/export', [
            'format' => 'csv',
            'exclude_contact_ids' => [$chidi->id],
        ]);
        $excludeResp->assertOk();
        $excludeCsv = $excludeResp->getContent();
        $this->assertStringContainsString('Adaeze Okafor', $excludeCsv);
        $this->assertStringContainsString('Tunde Bakare', $excludeCsv);
        $this->assertStringNotContainsString('Chidi Nwosu', $excludeCsv);

        // Combining circle_id + exclude_contact_ids exports only non-excluded contacts in that circle
        $work = Circle::query()->create(['name' => 'Work', 'slug' => 'work', 'color' => '#22C55E']);
        $ada->circles()->sync([$work->id]);
        $chidi->circles()->sync([$work->id]);

        $circleExcludeResp = $this->withToken($token)->postJson('/api/v1/contacts/export', [
            'format' => 'csv',
            'circle_id' => $work->id,
            'exclude_contact_ids' => [$chidi->id],
        ]);
        $circleExcludeResp->assertOk();
        $circleExcludeCsv = $circleExcludeResp->getContent();
        $this->assertStringContainsString('Adaeze Okafor', $circleExcludeCsv);
        $this->assertStringNotContainsString('Chidi Nwosu', $circleExcludeCsv);
        $this->assertStringNotContainsString('Tunde Bakare', $circleExcludeCsv);
    }
}
