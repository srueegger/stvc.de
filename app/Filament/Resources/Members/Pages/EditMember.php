<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\MemberActions;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Schemas\MemberForm;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class EditMember extends EditRecord
{
    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        return MemberActions::all();
    }

    /**
     * The select drops unknown values before validation; checking the raw state
     * keeps a manipulated request from silently ending in syncRoles([]).
     */
    protected function beforeValidate(): void
    {
        $unknown = array_diff((array) ($this->data['role_names'] ?? []), array_keys(MemberForm::ROLES));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['data.role_names' => 'Unbekannte Rolle.']);
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $record */
        $record = $this->getRecord();
        $data['role_names'] = $record->getRoleNames()->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        $roles = array_key_exists('role_names', $data) ? array_values((array) $data['role_names']) : null;
        unset($data['role_names']);

        DB::transaction(function () use ($record, $data, $roles): void {
            $oldEmail = $record->email;
            $oldRoles = $record->getRoleNames()->sort()->values()->all();

            if (array_key_exists('email', $data) && $data['email'] !== $oldEmail) {
                $record->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();

                // Open reclaim links of the old address.
                if (filled($oldEmail)) {
                    DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
                }

                // No addresses in the log: it outlives the anonymization.
                activity('members')->performedOn($record)->causedBy(auth()->user())->log('email-changed');
            }

            if ($roles !== null) {
                $new = collect($roles)->sort()->values()->all();

                if ($new !== $oldRoles) {
                    $record->syncRoles(array_map(fn (string $name) => Role::findOrCreate($name, 'web'), $roles));

                    activity('members')->performedOn($record)->causedBy(auth()->user())
                        ->withProperties(['from' => $oldRoles, 'to' => $new])
                        ->log('roles-changed');
                }
            }
        });

        return $record;
    }
}
