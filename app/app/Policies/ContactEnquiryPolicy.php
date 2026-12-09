<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\ContactEnquiry;
use App\Models\User;

/** The contact form inbox. */
class ContactEnquiryPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewAny' => P::ENQUIRIES_VIEW,
            'view' => P::ENQUIRIES_VIEW,
            'update' => P::ENQUIRIES_MANAGE,
            'delete' => P::ENQUIRIES_MANAGE,
        ];
    }

    public function viewAny(User $user): bool
    {
        return $this->staffMay($user, 'viewAny');
    }

    public function view(User $user, ContactEnquiry $enquiry): bool
    {
        return $this->staffMay($user, 'view');
    }

    public function update(User $user, ContactEnquiry $enquiry): bool
    {
        return $this->staffMay($user, 'update');
    }

    public function delete(User $user, ContactEnquiry $enquiry): bool
    {
        return $this->staffMay($user, 'delete');
    }
}
