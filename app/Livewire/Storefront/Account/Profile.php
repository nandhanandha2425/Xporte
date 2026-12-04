<?php

namespace App\Livewire\Storefront\Account;

use App\Models\User;
use App\Support\Tax\IndianStates;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The buyer's account page: contact details, company and billing address, and password. Runs in the customer's own
 * database context, so row-level security limits it to their own rows.
 */
#[Title('Your account')]
class Profile extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $company_name = '';

    public string $gstin = '';

    public string $address_line1 = '';

    public string $address_line2 = '';

    public string $city = '';

    public string $state_code = '';

    public string $pincode = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = $this->user();
        $profile = $user->customerProfile;

        $this->name = $user->name;
        $this->phone = (string) $user->phone;
        $this->company_name = (string) $profile?->company_name;
        $this->gstin = (string) $profile?->gstin;
        $this->address_line1 = (string) $profile?->address_line1;
        $this->address_line2 = (string) $profile?->address_line2;
        $this->city = (string) $profile?->city;
        $this->state_code = (string) $profile?->state_code;
        $this->pincode = (string) $profile?->pincode;
    }

    public function saveProfile(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9 ]{8,16}$/'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'state_code' => ['nullable', Rule::in(IndianStates::codes())],
            'pincode' => ['nullable', 'string', 'regex:/^[1-9][0-9]{5}$/'],
        ], [
            'phone.regex' => 'Enter a phone number with 10 to 15 digits.',
            'gstin.regex' => 'Enter a 15-character GSTIN in capital letters.',
            'pincode.regex' => 'Enter a 6-digit PIN code.',
        ]);

        $user = $this->user();
        DB::transaction(function () use ($user, $data): void {
            $user->update(['name' => $data['name'], 'phone' => $data['phone'] ?: null]);
            $user->customerProfile()->updateOrCreate([], [
                'company_name' => $data['company_name'] ?: null,
                'gstin' => $data['gstin'] ?: null,
                'address_line1' => $data['address_line1'] ?: null,
                'address_line2' => $data['address_line2'] ?: null,
                'city' => $data['city'] ?: null,
                'state_code' => $data['state_code'] ?: null,
                'pincode' => $data['pincode'] ?: null,
            ]);
        });

        session()->flash('status', 'Your details are saved.');
    }

    public function changePassword(): void
    {
        $this->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        $this->user()->update(['password' => $this->password]);
        $this->reset('current_password', 'password', 'password_confirmation');

        session()->flash('status', 'Your password is changed.');
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isCustomer() && $user->isActive() && $user->email_verified_at !== null, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.storefront.account.profile', [
            'email' => $this->user()->email,
            'states' => IndianStates::options(),
        ]);
    }
}
