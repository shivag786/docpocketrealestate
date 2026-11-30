<?php

namespace Tests\Feature\Member;

use App\Enums\Gender;
use App\Enums\MemberStatus;
use App\Enums\NomineeRelation;
use App\Enums\RelationType;
use App\Enums\Salutation;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberMediaService;
use App\Support\UploadLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The profile, KYC, address and nominee fields added on 2026-09-02.
 *
 * The rules under test are the ones a wrong answer would be expensive for:
 * a KYC number stored in a shape the unique index cannot match, a current
 * address silently duplicated from the permanent one, an age that disagrees
 * with the date of birth beside it, and an identity document reachable without
 * signing in.
 */
class MemberProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rahul Sharma',
            'mobile' => '9876543210',
            'designation' => config('company.designations.default'),
            'joining_date' => now()->subMonth()->format('Y-m-d'),
            'status' => MemberStatus::Active->value,
        ], $overrides);
    }

    // -----------------------------------------------------------------
    // Everything is optional
    // -----------------------------------------------------------------

    #[Test]
    public function a_member_can_still_be_registered_with_none_of_the_new_fields(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload())
            ->assertRedirect();

        $member = Member::firstWhere('mobile', '9876543210');

        $this->assertNotNull($member);
        $this->assertNull($member->aadhaar_number);
        $this->assertNull($member->dob);
        $this->assertNull($member->nominee_name);
        $this->assertFalse($member->same_as_permanent);
    }

    #[Test]
    public function the_full_profile_is_stored(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'salutation' => Salutation::Mr->value,
                'gender' => Gender::Male->value,
                'dob' => '1990-04-17',
                'relation_type' => RelationType::Son->value,
                'relative_name' => 'Ram Kumar Sharma',
                'alternate_mobile' => '9000000001',
                'aadhaar_number' => '1234 5678 9012',
                'pan_number' => 'abcde1234f',
                'address' => '12 MG Road',
                'permanent_city' => 'Indore',
                'permanent_state' => 'Madhya Pradesh',
                'permanent_pincode' => '452001',
                'current_address' => '9 Ring Road',
                'current_city' => 'Bhopal',
                'current_state' => 'Madhya Pradesh',
                'current_pincode' => '462001',
                'nominee_name' => 'Sunita Sharma',
                'nominee_relation' => NomineeRelation::Spouse->value,
                'nominee_age' => 34,
                'nominee_gender' => Gender::Female->value,
                'nominee_mobile' => '9000000002',
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');

        $this->assertSame(Salutation::Mr, $member->salutation);
        $this->assertSame(Gender::Male, $member->gender);
        $this->assertSame('1990-04-17', $member->dob->format('Y-m-d'));
        $this->assertSame(RelationType::Son, $member->relation_type);
        $this->assertSame('S/O Ram Kumar Sharma', $member->relationLine());
        $this->assertSame('Mr. Rahul Sharma', $member->displayName());

        // Stored canonically, not as typed.
        $this->assertSame('123456789012', $member->aadhaar_number);
        $this->assertSame('ABCDE1234F', $member->pan_number);
        $this->assertSame('1234 5678 9012', $member->formattedAadhaar());

        $this->assertSame('Bhopal', $member->current_city);
        $this->assertSame(NomineeRelation::Spouse, $member->nominee_relation);
        $this->assertTrue($member->hasNominee());
    }

    // -----------------------------------------------------------------
    // KYC numbers
    // -----------------------------------------------------------------

    #[Test]
    public function an_aadhaar_number_must_be_twelve_digits(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload(['aadhaar_number' => '12345']))
            ->assertSessionHasErrors('aadhaar_number');
    }

    #[Test]
    public function an_aadhaar_number_rejects_letters(): void
    {
        // The letters are stripped before validation, so what remains is too
        // short — the operator is told the number is wrong either way.
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload(['aadhaar_number' => 'ABCD56789012']))
            ->assertSessionHasErrors('aadhaar_number');
    }

    #[Test]
    public function two_members_cannot_share_an_aadhaar_number(): void
    {
        Member::factory()->create(['aadhaar_number' => '123456789012']);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'aadhaar_number' => '1234-5678-9012',
            ]))
            ->assertSessionHasErrors('aadhaar_number');
    }

    #[Test]
    public function a_pan_must_match_the_statutory_format(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload(['pan_number' => '1234ABCDEF']))
            ->assertSessionHasErrors('pan_number');
    }

    #[Test]
    public function two_members_cannot_share_a_pan(): void
    {
        Member::factory()->create(['pan_number' => 'ABCDE1234F']);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload(['pan_number' => 'abcde1234f']))
            ->assertSessionHasErrors('pan_number');
    }

    #[Test]
    public function a_member_keeps_its_own_kyc_numbers_when_edited(): void
    {
        $member = Member::factory()->create([
            'aadhaar_number' => '123456789012',
            'pan_number' => 'ABCDE1234F',
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.members.update', $member), $this->payload([
                'name' => 'Rahul Sharma Edited',
                'mobile' => $member->mobile,
                'designation' => $member->designation,
                'aadhaar_number' => '1234 5678 9012',
                'pan_number' => 'ABCDE1234F',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('Rahul Sharma Edited', $member->refresh()->name);
    }

    // -----------------------------------------------------------------
    // Age and date of birth
    // -----------------------------------------------------------------

    #[Test]
    public function a_date_of_birth_wins_over_a_typed_age(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'dob' => now()->subYears(30)->format('Y-m-d'),
                'age' => 55,
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');

        // The typed 55 is discarded rather than stored beside a DOB that says
        // otherwise, and the age reported is the derived one.
        $this->assertNull($member->age);
        $this->assertSame(30, $member->currentAge());
    }

    #[Test]
    public function an_age_is_kept_when_there_is_no_date_of_birth(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload(['age' => 42]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');

        $this->assertSame(42, $member->age);
        $this->assertSame(42, $member->currentAge());
    }

    #[Test]
    public function a_date_of_birth_cannot_be_in_the_future(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'dob' => now()->addDay()->format('Y-m-d'),
            ]))
            ->assertSessionHasErrors('dob');
    }

    // -----------------------------------------------------------------
    // Addresses
    // -----------------------------------------------------------------

    #[Test]
    public function same_as_permanent_clears_the_current_address_and_mirrors_it(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'address' => '12 MG Road',
                'permanent_city' => 'Indore',
                'permanent_state' => 'Madhya Pradesh',
                'permanent_pincode' => '452001',
                'same_as_permanent' => '1',
                // Deliberately submitted as well: the flag must win, so that a
                // later correction to the permanent address carries across
                // instead of leaving a stale copy behind.
                'current_address' => 'Somewhere else entirely',
                'current_city' => 'Bhopal',
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');

        $this->assertTrue($member->same_as_permanent);
        $this->assertNull($member->current_address);
        $this->assertNull($member->current_city);

        $this->assertSame(
            '12 MG Road, Indore, Madhya Pradesh 452001',
            $member->currentAddress()['text']
        );
    }

    #[Test]
    public function correcting_the_permanent_address_carries_into_the_mirrored_current_one(): void
    {
        $member = Member::factory()->create([
            'address' => '12 MG Road',
            'permanent_city' => 'Indore',
            'same_as_permanent' => true,
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.members.update', $member), $this->payload([
                'mobile' => $member->mobile,
                'designation' => $member->designation,
                'address' => '48 New Palasia',
                'permanent_city' => 'Indore',
                'same_as_permanent' => '1',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('48 New Palasia, Indore', $member->refresh()->currentAddress()['text']);
    }

    #[Test]
    public function a_state_must_come_from_the_indian_list(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'permanent_state' => 'Bavaria',
            ]))
            ->assertSessionHasErrors('permanent_state');
    }

    #[Test]
    public function a_pincode_must_be_six_digits(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'permanent_pincode' => '4520',
            ]))
            ->assertSessionHasErrors('permanent_pincode');
    }

    // -----------------------------------------------------------------
    // Nominee and parentage: half-filled pairs
    // -----------------------------------------------------------------

    #[Test]
    public function a_nominee_name_requires_a_relationship(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'nominee_name' => 'Sunita Sharma',
            ]))
            ->assertSessionHasErrors('nominee_relation');
    }

    #[Test]
    public function a_relationship_requires_the_relatives_name(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'relation_type' => RelationType::Son->value,
            ]))
            ->assertSessionHasErrors('relative_name');
    }

    #[Test]
    public function a_half_filled_parentage_pair_prints_nothing(): void
    {
        $member = Member::factory()->create([
            'relation_type' => RelationType::Son,
            'relative_name' => null,
        ]);

        $this->assertNull($member->relationLine());
    }

    // -----------------------------------------------------------------
    // Mobile numbers
    // -----------------------------------------------------------------

    #[Test]
    public function a_mobile_number_must_be_exactly_ten_digits(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload(['mobile' => '98765']))
            ->assertSessionHasErrors('mobile');
    }

    #[Test]
    public function a_pasted_country_code_is_stripped_rather_than_rejected(): void
    {
        // Numbers arrive copied out of WhatsApp. All three shapes below are the
        // same subscriber, and storing them as three strings would make the
        // uniqueness check on `mobile` meaningless.
        foreach (['+91 98765 43210', '091-9876543210', '09876543210'] as $index => $typed) {
            $member = Member::factory()->create();

            $this->actingAs($this->admin)
                ->put(route('admin.members.update', $member), $this->payload([
                    'mobile' => $typed,
                    'designation' => $member->designation,
                ]))
                ->assertSessionHasNoErrors();

            $this->assertSame('9876543210', $member->refresh()->mobile, "shape #{$index} was not normalised");

            // Freed up for the next shape, since mobile is unique.
            $member->forceDelete();
        }
    }

    #[Test]
    public function the_alternate_and_nominee_numbers_are_also_ten_digits(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'alternate_mobile' => '12345',
                'nominee_mobile' => '999',
            ]))
            ->assertSessionHasErrors(['alternate_mobile', 'nominee_mobile']);
    }

    #[Test]
    public function the_alternate_number_cannot_repeat_the_main_one(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'mobile' => '9876543210',
                'alternate_mobile' => '+91 98765 43210',
            ]))
            ->assertSessionHasErrors('alternate_mobile');
    }

    #[Test]
    public function a_number_stored_before_the_ten_digit_rule_is_shown_as_it_is(): void
    {
        // This application has one: a nominee number captured with its country
        // code before the rule tightened. Trimming it on screen would turn a
        // wrong number into a different wrong number that LOOKS right, and the
        // next unrelated save would store it. It is shown in full, over the
        // limit, so the operator can see what is actually on file and fix it.
        $member = Member::factory()->create(['nominee_mobile' => '8962144265288']);

        $this->actingAs($this->admin)
            ->get(route('admin.members.edit', $member))
            ->assertOk()
            ->assertSee('value="8962144265288"', false)
            ->assertSee('13/10')
            ->assertSee('is-over', false);
    }

    #[Test]
    public function a_complete_number_is_marked_as_complete(): void
    {
        $member = Member::factory()->create(['mobile' => '9876543210']);

        $this->actingAs($this->admin)
            ->get(route('admin.members.edit', $member))
            ->assertOk()
            ->assertSee('10/10')
            ->assertSee('is-complete', false);
    }

    // -----------------------------------------------------------------
    // Nominee: the "Other" relationship
    // -----------------------------------------------------------------

    #[Test]
    public function choosing_other_requires_the_relationship_to_be_typed(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'nominee_name' => 'Ravi Verma',
                'nominee_relation' => NomineeRelation::Other->value,
            ]))
            ->assertSessionHasErrors('nominee_relation_other');
    }

    #[Test]
    public function a_typed_relationship_is_stored_and_shown_in_place_of_other(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'nominee_name' => 'Ravi Verma',
                'nominee_relation' => NomineeRelation::Other->value,
                'nominee_relation_other' => 'Family friend',
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');

        $this->assertSame('Family friend', $member->nominee_relation_other);

        // "Other" is never shown on its own — the explanation replaces it.
        $this->assertSame('Family friend', $member->nomineeRelationLabel());
    }

    #[Test]
    public function switching_away_from_other_clears_the_typed_relationship(): void
    {
        $member = Member::factory()->create([
            'nominee_name' => 'Ravi Verma',
            'nominee_relation' => NomineeRelation::Other,
            'nominee_relation_other' => 'Family friend',
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.members.update', $member), $this->payload([
                'mobile' => $member->mobile,
                'designation' => $member->designation,
                'nominee_name' => 'Ravi Verma',
                'nominee_relation' => NomineeRelation::Brother->value,
                // Deliberately still posted, as a hidden field would be.
                'nominee_relation_other' => 'Family friend',
            ]))
            ->assertSessionHasNoErrors();

        $member->refresh();

        $this->assertNull($member->nominee_relation_other);
        $this->assertSame('Brother', $member->nomineeRelationLabel());
    }

    // -----------------------------------------------------------------
    // Files
    // -----------------------------------------------------------------

    #[Test]
    public function a_passport_photo_is_stored_privately_and_never_on_the_public_disk(): void
    {
        Storage::fake(MemberMediaService::DISK);
        Storage::fake('public');

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'photo' => UploadedFile::fake()->image('rahul.jpg', 700, 900),
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');

        $this->assertNotNull($member->photo_path);
        Storage::disk(MemberMediaService::DISK)->assertExists($member->photo_path);

        // The whole point of the private disk: nothing lands where a guessed
        // URL could reach it.
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    #[Test]
    public function an_upload_is_converted_to_webp_under_a_name_that_gives_nothing_away(): void
    {
        Storage::fake(MemberMediaService::DISK);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'name' => 'Rahul Sharma',
                'aadhaar_file' => UploadedFile::fake()->image('aadhaar copy FINAL (2).jpg', 900, 600),
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');
        $path = $member->aadhaar_file_path;

        $this->assertStringEndsWith('.webp', $path);

        // Neither the operator's filename nor the member's name becomes a path
        // on the server.
        $this->assertStringNotContainsString('FINAL', $path);
        $this->assertStringNotContainsString('Rahul', $path);
        $this->assertStringNotContainsString('.jpg', $path);

        // And the bytes really are WebP, not a renamed JPEG.
        $bytes = Storage::disk(MemberMediaService::DISK)->get($path);
        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame('WEBP', substr($bytes, 8, 4));
    }

    #[Test]
    public function an_oversized_scan_is_capped_rather_than_stored_whole(): void
    {
        Storage::fake(MemberMediaService::DISK);

        $max = (int) config('members.uploads.store.max_dimension', 2000);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'aadhaar_file' => UploadedFile::fake()->image('huge.jpg', $max + 800, 1200),
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');

        $info = getimagesizefromstring(
            Storage::disk(MemberMediaService::DISK)->get($member->aadhaar_file_path)
        );

        $this->assertSame($max, $info[0]);
        // The aspect ratio survives the cap; only the scale changes.
        $this->assertSame((int) round(1200 * ($max / ($max + 800))), $info[1]);
    }

    #[Test]
    public function a_pdf_is_no_longer_accepted_as_a_kyc_scan(): void
    {
        // Client-confirmed 2026-09-02: images only. A PDF cannot be previewed
        // in the widget, and an operator who cannot see what they attached
        // finds out weeks later that it was the wrong page.
        Storage::fake(MemberMediaService::DISK);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'aadhaar_file' => UploadedFile::fake()->create('aadhaar.pdf', 200, 'application/pdf'),
            ]))
            ->assertSessionHasErrors('aadhaar_file');
    }

    #[Test]
    public function kyc_scans_are_stored_and_served_to_signed_in_staff(): void
    {
        Storage::fake(MemberMediaService::DISK);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'aadhaar_file' => UploadedFile::fake()->image('aadhaar.jpg'),
            ]))
            ->assertSessionHasNoErrors();

        $member = Member::firstWhere('mobile', '9876543210');
        $this->assertNotNull($member->aadhaar_file_path);

        $this->actingAs($this->admin)
            ->get(route('admin.members.media', ['member' => $member, 'kind' => 'aadhaar_file']))
            ->assertOk();
    }

    #[Test]
    public function a_guest_cannot_read_a_members_identity_document(): void
    {
        Storage::fake(MemberMediaService::DISK);

        // Built through the service rather than the form, because actingAs()
        // stays in force for the rest of a test — a request made after one
        // would not be a guest at all, and the assertion would prove nothing.
        $member = Member::factory()->create();

        app(MemberMediaService::class)->sync($member, [
            'aadhaar_file' => UploadedFile::fake()->image('aadhaar.jpg'),
        ]);

        $this->assertNotNull($member->refresh()->aadhaar_file_path);

        $this->get(route('admin.members.media', ['member' => $member, 'kind' => 'aadhaar_file']))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function an_unknown_media_kind_is_not_found(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->admin)
            ->get(route('admin.members.media', ['member' => $member, 'kind' => 'passport']))
            ->assertNotFound();
    }

    #[Test]
    public function replacing_a_photo_removes_the_file_it_replaced(): void
    {
        Storage::fake(MemberMediaService::DISK);

        $member = Member::factory()->create();

        $this->actingAs($this->admin)->put(route('admin.members.update', $member), $this->payload([
            'mobile' => $member->mobile,
            'designation' => $member->designation,
            'photo' => UploadedFile::fake()->image('first.jpg'),
        ]));

        $first = $member->refresh()->photo_path;
        $this->assertNotNull($first);

        // A second later, so the timestamped filename differs from the first.
        $this->travel(1)->second();

        $this->actingAs($this->admin)->put(route('admin.members.update', $member), $this->payload([
            'mobile' => $member->mobile,
            'designation' => $member->designation,
            'photo' => UploadedFile::fake()->image('second.jpg'),
        ]));

        $second = $member->refresh()->photo_path;

        $this->assertNotSame($first, $second);
        Storage::disk(MemberMediaService::DISK)->assertMissing($first);
        Storage::disk(MemberMediaService::DISK)->assertExists($second);
    }

    #[Test]
    public function an_edit_that_does_not_mention_a_file_keeps_the_stored_one(): void
    {
        Storage::fake(MemberMediaService::DISK);

        $member = Member::factory()->create();

        $this->actingAs($this->admin)->put(route('admin.members.update', $member), $this->payload([
            'mobile' => $member->mobile,
            'designation' => $member->designation,
            'photo' => UploadedFile::fake()->image('first.jpg'),
        ]));

        $stored = $member->refresh()->photo_path;

        // An operator correcting a mobile number must not lose the photo.
        $this->actingAs($this->admin)->put(route('admin.members.update', $member), $this->payload([
            'mobile' => '9998887776',
            'designation' => $member->designation,
        ]));

        $this->assertSame($stored, $member->refresh()->photo_path);
        Storage::disk(MemberMediaService::DISK)->assertExists($stored);
    }

    #[Test]
    public function a_stored_file_is_deleted_only_when_removal_is_explicit(): void
    {
        Storage::fake(MemberMediaService::DISK);

        $member = Member::factory()->create();

        $this->actingAs($this->admin)->put(route('admin.members.update', $member), $this->payload([
            'mobile' => $member->mobile,
            'designation' => $member->designation,
            'photo' => UploadedFile::fake()->image('first.jpg'),
        ]));

        $stored = $member->refresh()->photo_path;

        $this->actingAs($this->admin)->put(route('admin.members.update', $member), $this->payload([
            'mobile' => $member->mobile,
            'designation' => $member->designation,
            'remove_photo' => '1',
        ]));

        $this->assertNull($member->refresh()->photo_path);
        Storage::disk(MemberMediaService::DISK)->assertMissing($stored);
    }

    // -----------------------------------------------------------------
    // The screens
    // -----------------------------------------------------------------

    #[Test]
    public function the_registration_form_offers_every_section(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.members.create'))->assertOk();

        foreach (['Personal details', 'Contact', 'Membership', 'Photo &amp; KYC', 'Address', 'Nominee'] as $heading) {
            $response->assertSee($heading, false);
        }

        // The states dropdown is the whole list, not a sample of it.
        $response->assertSee('Madhya Pradesh')
            ->assertSee('Andaman and Nicobar Islands')
            ->assertSee('Ladakh');
    }

    #[Test]
    public function the_registration_form_starts_with_the_first_sections_open(): void
    {
        // Data entry: the operator should be typing, not clicking panels open.
        $this->actingAs($this->admin)
            ->get(route('admin.members.create'))
            ->assertOk()
            ->assertSee('id="section-identity" class="member-section-body-wrap collapse show', false);
    }

    #[Test]
    public function the_edit_form_starts_with_every_section_closed(): void
    {
        // Correction, not data entry: nothing is open until the operator picks
        // the section they came to change.
        $member = Member::factory()->create();

        $this->actingAs($this->admin)
            ->get(route('admin.members.edit', $member))
            ->assertOk()
            ->assertDontSee('member-section-body-wrap collapse show', false);
    }

    #[Test]
    public function a_section_holding_an_error_is_reopened_when_the_form_comes_back(): void
    {
        // A validation message inside a collapsed panel is a form that looks
        // like it silently failed.
        $this->actingAs($this->admin)
            ->from(route('admin.members.create'))
            ->post(route('admin.members.store'), $this->payload(['aadhaar_number' => '123']))
            ->assertRedirect(route('admin.members.create'));

        $this->actingAs($this->admin)
            ->get(route('admin.members.create'))
            ->assertOk()
            ->assertSee('id="section-kyc" class="member-section-body-wrap collapse show', false);
    }

    #[Test]
    public function the_profile_reports_missing_details_in_words(): void
    {
        $member = Member::factory()->create([
            'aadhaar_number' => null,
            'pan_number' => null,
            'nominee_name' => null,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.members.show', $member))
            ->assertOk()
            ->assertSee('Not recorded')
            ->assertSee('No nominee recorded');
    }

    #[Test]
    public function the_profile_shows_the_stored_profile(): void
    {
        $member = Member::factory()->create([
            'salutation' => Salutation::Mrs,
            'name' => 'Sunita Sharma',
            'gender' => Gender::Female,
            'relation_type' => RelationType::Wife,
            'relative_name' => 'Rahul Sharma',
            'aadhaar_number' => '123456789012',
            'pan_number' => 'ABCDE1234F',
            'nominee_name' => 'Aarav Sharma',
            'nominee_relation' => NomineeRelation::Son,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.members.show', $member))
            ->assertOk()
            ->assertSee('Mrs. Sunita Sharma')
            ->assertSee('W/O Rahul Sharma')
            ->assertSee('1234 5678 9012')
            ->assertSee('ABCDE1234F')
            ->assertSee('Aarav Sharma');
    }

    #[Test]
    public function a_file_php_discarded_is_explained_instead_of_merely_failing(): void
    {
        // Laravel's own message for this is "The Aadhaar scan failed to
        // upload" — true, and no use to anybody. PHP threw the file away
        // before the application saw it, and the only thing that helps is
        // being told the real ceiling.
        Storage::fake(MemberMediaService::DISK);

        $discarded = new UploadedFile(
            UploadedFile::fake()->image('aadhaar.jpg')->getRealPath(),
            'aadhaar.jpg',
            'image/jpeg',
            UPLOAD_ERR_INI_SIZE,
            true,
        );

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), $this->payload([
                'aadhaar_file' => $discarded,
            ]))
            ->assertSessionHasErrors('aadhaar_file');

        $message = session('errors')->first('aadhaar_file');

        $this->assertStringContainsString('too large for the server', $message);
        $this->assertStringNotContainsString('failed to upload', $message);
    }

    #[Test]
    public function the_form_advertises_the_limit_this_server_can_actually_keep(): void
    {
        $expected = UploadLimit::effectiveKb(
            (int) config('members.uploads.document.max_kb', 8192)
        );

        $this->actingAs($this->admin)
            ->get(route('admin.members.create'))
            ->assertOk()
            ->assertSee('data-max-kb="'.$expected.'"', false);
    }

    // -----------------------------------------------------------------
    // Search
    // -----------------------------------------------------------------

    #[Test]
    public function staff_can_find_a_member_by_a_spaced_aadhaar_number(): void
    {
        Member::factory()->create([
            'name' => 'Rahul Sharma',
            'aadhaar_number' => '123456789012',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['q' => '1234 5678 9012']))
            ->assertOk()
            ->assertSee('Rahul Sharma');
    }

    #[Test]
    public function a_name_search_does_not_run_the_kyc_clauses(): void
    {
        // "%RAHUL%" cannot match a digits-only column, so running it on every
        // member search is pure cost. The guard is that a name search still
        // finds its member and nothing else.
        Member::factory()->create(['name' => 'Rahul Sharma', 'aadhaar_number' => '123456789012']);
        Member::factory()->create(['name' => 'Sunita Verma']);

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['q' => 'Rahul']))
            ->assertOk()
            ->assertSee('Rahul Sharma')
            ->assertDontSee('Sunita Verma');
    }

    #[Test]
    public function a_kyc_search_says_which_number_matched(): void
    {
        // The results table shows ID, name and mobile — none of which is the
        // number the operator typed. Without this the row gives no sign of why
        // it came back.
        Member::factory()->create(['name' => 'Rahul Sharma', 'aadhaar_number' => '123456789012']);

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['q' => '1234 5678 9012']))
            ->assertOk()
            ->assertSee('Aadhaar 1234 5678 9012');
    }

    #[Test]
    public function a_partial_kyc_number_still_finds_the_member(): void
    {
        // Staff read the last digits off a card rather than all twelve.
        Member::factory()->create(['name' => 'Rahul Sharma', 'aadhaar_number' => '123456789012']);
        Member::factory()->create(['name' => 'Sunita Verma', 'pan_number' => 'ABCDE1234F']);

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['q' => '9012']))
            ->assertOk()
            ->assertSee('Rahul Sharma');

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['q' => 'abcde12']))
            ->assertOk()
            ->assertSee('Sunita Verma');
    }

    #[Test]
    public function the_search_box_says_that_kyc_numbers_are_searchable(): void
    {
        // An operator has no way to guess this, and the case it exists for is
        // a member at the counter holding their Aadhaar card and nothing else.
        $this->actingAs($this->admin)
            ->get(route('admin.members.index'))
            ->assertOk()
            ->assertSee('Aadhaar or PAN')
            ->assertSee('spacing and capitals are ignored');
    }

    #[Test]
    public function staff_can_find_a_member_by_a_lowercase_pan(): void
    {
        Member::factory()->create([
            'name' => 'Rahul Sharma',
            'pan_number' => 'ABCDE1234F',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['q' => 'abcde1234f']))
            ->assertOk()
            ->assertSee('Rahul Sharma');
    }
}
