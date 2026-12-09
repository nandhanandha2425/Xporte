<?php

use App\Domain\Moderation\ContactInfoDetector;

it('recognises contact details in supplier copy', function (string $text, string $kind) {
    expect(array_column((new ContactInfoDetector)->detect($text), 'kind'))->toContain($kind);
})->with([
    'Indian phone' => ['Call +91 (98765) 43210 for samples.', 'phone'],
    'international phone' => ['Phone +44 20 7946 0958.', 'phone'],
    'unicode digits' => ['WhatsApp ९८७६५ ४३२१०.', 'phone'],
    'spoken digits' => ['nine eight seven six five four three two one zero', 'phone'],
    'visual substitutions' => ['Phone 98O65·432lO.', 'phone'],
    'plain email' => ['Reach us at factory.sales@example.test', 'email'],
    'spoken email' => ['Reach us at factory.sales [at] example (dot) test', 'email'],
    'bare domain' => ['See example.co.in/catalog', 'url'],
    'WhatsApp URL' => ['Reach us on https://wa.me/919876543210', 'url'],
    'Telegram address' => ['Details via t.me/supplier', 'url'],
    'social handle' => ['Instagram: @fixture_supplier', 'social_handle'],
    'UPI handle' => ['Samples: fixture.vendor@okicici', 'payment_id'],
]);

it('leaves borderline matches for moderation', function () {
    expect((new ContactInfoDetector)->detect('Contact 123-456-789'))->toBe([
        ['kind' => 'phone', 'match' => '123-456-789', 'requires_review' => true],
    ]);
});

it('accepts ordinary sourcing details', function () {
    expect((new ContactInfoDetector)->detect('Pack of 100 pieces, HSN 6109, ₹240 each. Fabric weight 180 GSM.'))->toBe([]);
});
