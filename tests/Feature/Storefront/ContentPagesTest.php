<?php

use App\Enums\BlocklistKind;
use App\Enums\EnquiryStatus;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\ContactEnquiry;
use App\Models\Faq;
use App\Models\SpamBlocklistEntry;
use App\Models\Vendor;
use App\Settings\GeneralSettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/*
 * Information pages (docs/plan.md §9.3): About Us, Terms, Privacy Policy and other content pages, FAQs, Become a
 * Supplier and Contact Us with its spam controls (§8.3).
 */

uses(RefreshDatabaseWithCatalog::class);

/** A complete contact form, opened a minute ago. */
function contactForm(array $overrides = []): array
{
    return [
        'name' => 'Asha Buyer',
        'email' => 'Asha@Example.test',
        'phone' => '+91 98200 00000',
        'company' => 'Asha Traders',
        'subject' => 'Bulk tote bags',
        'message' => 'Please contact me about 2,000 printed tote bags.',
        'started_at' => Crypt::encryptString((string) now()->subMinute()->getTimestamp()),
        ...$overrides,
    ];
}

function contactEnquiries(): int
{
    return app(DatabaseContext::class)->asSystem(fn () => ContactEnquiry::query()->count());
}

it('answers About, terms and privacy before an admin publishes them', function () {
    $this->get('/about')->assertOk()
        ->assertSee(['About us', 'How quotations work', 'Custom Manufacturing', 'Your contact details are not passed to suppliers'])
        ->assertDontSee('<meta name="robots"', false);
    $this->get('/terms')->assertOk()
        ->assertSee(['Terms of use', 'We are preparing our terms of use'])
        ->assertSee('<meta name="robots" content="noindex, follow">', false);
    $this->get('/privacy')->assertOk()
        ->assertSee(['Privacy policy', 'how we handle your information'])
        ->assertSee('<meta name="robots" content="noindex, follow">', false);
    $this->get('/pages/shipping')->assertNotFound();

    expect((string) $this->get('/sitemap.xml')->getContent())->toContain('<loc>'.route('storefront.about').'</loc>')
        ->not->toContain(route('storefront.terms'))
        ->not->toContain(route('storefront.privacy'));
});

it('shows published content pages and cleans their HTML again on the way out', function () {
    CmsPage::query()->create([
        'slug' => 'terms', 'title' => 'Terms of Use', 'body' => '<h2>Quotations</h2><p>Offers are valid until the date shown.</p>',
        'is_published' => true, 'published_at' => now(),
    ]);
    // Written straight into the database, so the admin form's cleaning never ran.
    DB::table('cms_pages')->insert([
        ['slug' => 'shipping', 'title' => 'Shipping', 'body' => '<p onclick="steal()">Dispatch times</p><script>steal()</script><a href="javascript:steal()">Track</a><img src="x" onerror="steal()">',
            'is_published' => true, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ['slug' => 'draft-page', 'title' => 'Draft', 'body' => '<p>Not yet</p>', 'is_published' => false, 'published_at' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->get('/terms')->assertOk()
        ->assertSee(['Terms of Use', 'Offers are valid until the date shown.', 'Last updated'])
        ->assertSee('<link rel="canonical" href="'.route('storefront.terms').'">', false)
        ->assertDontSee('<meta name="robots"', false);

    $shipping = (string) $this->get('/pages/shipping')->assertOk()->assertSee('Dispatch times')->getContent();
    expect($shipping)->not->toContain('<script>steal', 'onclick=', 'javascript:steal', 'onerror=');

    $this->get('/pages/terms')->assertStatus(301)->assertRedirect('/terms');
    $this->get('/pages/draft-page')->assertNotFound();

    expect((string) $this->get('/sitemap.xml')->getContent())
        ->toContain('<loc>'.route('storefront.terms').'</loc>', '<loc>'.route('storefront.pages.show', ['slug' => 'shipping']).'</loc>')
        ->not->toContain('draft-page')
        ->not->toContain(route('storefront.privacy'));
});

it('groups FAQs by topic and shows supplier questions on the Become a supplier page', function () {
    Faq::query()->create(['question' => 'How do quotations work?', 'answer' => "Send one request.\nOur team replies by email.", 'topic' => 'quotations', 'sort_order' => 1]);
    Faq::query()->create(['question' => 'Who can sell here?', 'answer' => 'Registered businesses that pass our review.', 'topic' => 'Suppliers', 'sort_order' => 2]);
    Faq::query()->create(['question' => 'Do you deliver abroad?', 'answer' => 'Not yet.', 'topic' => null, 'sort_order' => 3]);
    Faq::query()->create(['question' => 'An unpublished question?', 'answer' => 'Hidden.', 'is_published' => false]);

    $page = $this->get('/faqs')->assertOk()
        ->assertSeeInOrder(['Quotations', 'How do quotations work?', 'Suppliers', 'Who can sell here?', 'General', 'Do you deliver abroad?'])
        ->assertDontSee('An unpublished question?');
    preg_match('~<script type="application/ld\+json">(\{"@context":"https://schema.org","@type":"FAQPage".*?)</script>~s', (string) $page->getContent(), $json);
    $faqPage = json_decode($json[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    expect(array_column($faqPage['mainEntity'], 'name'))->toBe(['How do quotations work?', 'Who can sell here?', 'Do you deliver abroad?'])
        ->and($faqPage['mainEntity'][0]['acceptedAnswer']['text'])->toBe("Send one request.\nOur team replies by email.");

    $this->get('/become-a-supplier')->assertOk()
        ->assertSee(['Grow your B2B sales', 'Supplier questions', 'Who can sell here?', 'Buyers never see', 'Phone and WhatsApp numbers'])
        ->assertDontSee('How do quotations work?')
        ->assertSee('href="'.route('filament.vendor.auth.register').'"', false);
});

it('sends contact messages to the admin inbox', function () {
    app(GeneralSettings::class)->fill(['support_email' => 'help@marketplace.test', 'support_phone' => '+91 22 4000 0000'])->save();

    $this->get('/contact')->assertOk()
        ->assertSee(['Send a message', 'help@marketplace.test', '+91 22 4000 0000'])
        ->assertSee('name="website"', false)
        ->assertSee('name="started_at"', false);

    $this->post('/contact', contactForm())
        ->assertRedirect('/contact')
        ->assertSessionHas('status', 'Thank you. Your message has been sent, and our team will reply by email.');

    $enquiry = app(DatabaseContext::class)->asSystem(fn () => ContactEnquiry::query()->sole());
    expect($enquiry->email)->toBe('asha@example.test')
        ->and($enquiry->subject)->toBe('Bulk tote bags')
        ->and($enquiry->status)->toBe(EnquiryStatus::New)
        ->and($enquiry->getRawOriginal('ip_hash'))->toHaveLength(64)
        ->and($enquiry->getRawOriginal('ip_hash'))->not->toContain('127.0.0.1');
});

it('asks for missing or malformed details', function () {
    $this->post('/contact', ['started_at' => contactForm()['started_at']])->assertSessionHasErrors(['name', 'email', 'subject', 'message']);
    $this->post('/contact', contactForm(['email' => 'not-an-email', 'phone' => 'call me', 'message' => 'Hi']))->assertSessionHasErrors(['email', 'phone', 'message']);
    $this->post('/contact', contactForm(['started_at' => Crypt::encryptString((string) now()->subHours(3)->getTimestamp())]))->assertSessionHasErrors('message');
    expect(contactEnquiries())->toBe(0);
});

it('quietly drops automated and blocked messages and limits repeated ones', function () {
    $thanked = fn ($response) => $response->assertRedirect('/contact')->assertSessionHas('status')->assertSessionHasNoErrors();

    $thanked($this->post('/contact', contactForm(['website' => 'https://spam.example'])));
    $thanked($this->post('/contact', contactForm(['started_at' => Crypt::encryptString((string) now()->getTimestamp())]))); // too fast
    $thanked($this->post('/contact', contactForm(['started_at' => 'forged'])));
    $thanked($this->post('/contact', contactForm(['started_at' => null])));
    expect(contactEnquiries())->toBe(0);

    app(DatabaseContext::class)->asSystem(fn () => SpamBlocklistEntry::query()->create(['kind' => BlocklistKind::Domain, 'value' => 'blocked.test', 'reason' => 'Spam']));
    $thanked($this->post('/contact', contactForm(['email' => 'someone@blocked.test'])));
    expect(contactEnquiries())->toBe(0);

    foreach (range(1, 3) as $attempt) {
        $thanked($this->post('/contact', contactForm(['email' => 'repeat@example.test'])));
    }
    $this->post('/contact', contactForm(['email' => 'repeat@example.test']))->assertSessionHasErrors('message');
    expect(contactEnquiries())->toBe(3);

    // Five messages an hour from one address, whatever the email.
    $this->post('/contact', contactForm(['email' => 'fifth@example.test']))->assertSessionHasNoErrors();
    $this->post('/contact', contactForm(['email' => 'sixth@example.test']))->assertSessionHasErrors('message');
    expect(contactEnquiries())->toBe(4);
});

it('saves the homepage manufacturing brief in the contact inbox with the published showroom', function () {
    $category = Category::factory()->create(['name' => 'Outerwear', 'slug' => 'outerwear-inquiry']);
    $supplier = Vendor::factory()->create(['slug' => 'outerwear-showroom', 'company_name' => 'Outerwear Works']);
    DB::table('catalog_vendors')->insert([
        'vendor_id' => $supplier->id,
        'slug' => $supplier->slug,
        'display_name' => $supplier->company_name,
    ]);

    $this->get(route('home', ['supplier' => $supplier->slug, 'category' => $category->slug]))
        ->assertOk()
        ->assertSee(['Send a manufacturing inquiry', 'Outerwear Works'])
        ->assertSee('name="supplier" value="outerwear-showroom"', false);

    $this->post('/contact', contactForm([
        'intent' => 'manufacturing',
        'category' => $category->slug,
        'supplier' => $supplier->slug,
        'quantity' => '500 pieces',
        'target_price' => 'USD 8–12 per unit',
        'interests' => ['sample', 'custom-manufacturing'],
    ]))->assertRedirect(route('home').'#inquiry')->assertSessionHas('showroom_inquiry_status');

    $enquiry = app(DatabaseContext::class)->asSystem(fn () => ContactEnquiry::query()->sole());
    expect($enquiry->subject)->toBe('Manufacturing inquiry · Outerwear')
        ->and($enquiry->message)->toContain(
            'Requested showroom: Outerwear Works (outerwear-showroom)',
            'Estimated quantity: 500 pieces',
            'Target price range: USD 8–12 per unit',
            'Interests: Request a sample, Custom manufacturing',
            'Please contact me about 2,000 printed tote bags.',
        );
});

it('validates the manufacturing inquiry without affecting the contact form error bag', function () {
    $this->post('/contact', contactForm(['intent' => 'manufacturing', 'category' => 'unavailable', 'company' => '']))
        ->assertRedirect(route('home').'#inquiry')->assertSessionHasErrorsIn('showroomInquiry', 'company');

    $this->post('/contact', contactForm(['intent' => 'manufacturing', 'category' => '_unsure', 'supplier' => 'unpublished-showroom']))
        ->assertRedirect(route('home').'#inquiry')->assertSessionHasErrorsIn('showroomInquiry', 'supplier');

    $this->post('/contact', contactForm(['intent' => 'manufacturing', 'category' => '_unsure', 'website' => 'https://spam.example']))
        ->assertRedirect(route('home').'#inquiry')->assertSessionHas('showroom_inquiry_status');

    expect(contactEnquiries())->toBe(0);
});
