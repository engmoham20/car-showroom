<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Services\ActivityLogger;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('إعدادات المعرض')]
class Showroom extends Component
{
    use AuthorizesPermissions;
    use WithFileUploads;

    public string $name = '';

    public string $address = '';

    public string $phone = '';

    public string $email = '';

    public string $tax_number = '';

    public string $invoice_note = '';

    public ?string $currentLogo = null;

    public $logo = null;

    public function mount(SettingsService $settings): void
    {
        $this->ensureCan('settings.view');
        $s = $settings->showroom();

        $this->name = (string) $s['showroom.name'];
        $this->address = (string) $s['showroom.address'];
        $this->phone = (string) $s['showroom.phone'];
        $this->email = (string) $s['showroom.email'];
        $this->tax_number = (string) $s['showroom.tax_number'];
        $this->invoice_note = (string) $s['showroom.invoice_note'];
        $this->currentLogo = $s['showroom.logo'];
    }

    public function save(SettingsService $settings): void
    {
        $this->ensureCan('settings.manage');

        $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'invoice_note' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [], ['name' => 'اسم المعرض', 'email' => 'البريد الإلكتروني']);

        if ($this->logo) {
            $path = $this->logo->store('settings', 'public');
            if ($this->currentLogo) {
                Storage::disk('public')->delete($this->currentLogo);
            }
            $this->currentLogo = $path;
            $settings->set('showroom.logo', $path);
            $this->logo = null;
        }

        foreach (['name', 'address', 'phone', 'email', 'tax_number', 'invoice_note'] as $field) {
            $settings->set('showroom.'.$field, trim($this->{$field}) === '' ? null : trim($this->{$field}));
        }

        ActivityLogger::log('update', 'settings', null, 'تحديث إعدادات المعرض');
        $this->dispatch('notify', type: 'success', message: 'تم حفظ الإعدادات');
    }

    public function render()
    {
        return view('livewire.settings.showroom', [
            'logoUrl' => $this->currentLogo ? Storage::disk('public')->url($this->currentLogo) : null,
        ]);
    }
}
