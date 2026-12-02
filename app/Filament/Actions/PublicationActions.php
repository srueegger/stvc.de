<?php

namespace App\Filament\Actions;

use App\Models\User;
use App\Publishing\InvalidTransition;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;
use App\Publishing\Publishable;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Model;

/**
 * Filament actions, column and filter for models using HasPublication.
 * Every action delegates to PublicationWorkflow and is only visible when
 * the workflow allows the transition for the current user and status.
 */
class PublicationActions
{
    /**
     * @return list<Action>
     */
    public static function make(): array
    {
        return [
            self::transition('submit', 'Einreichen', 'info', Heroicon::OutlinedPaperAirplane)
                ->modalDescription('Der Beitrag wird der Chefredaktion zur Prüfung vorgelegt.'),

            self::transition('reject', 'Zurückweisen', 'warning', Heroicon::OutlinedArrowUturnLeft),

            self::transition('publish', 'Veröffentlichen', 'success', Heroicon::OutlinedGlobeAlt,
                fn (PublicationWorkflow $workflow, Model&Publishable $record, User $user, array $data) => $workflow->publish(
                    $record,
                    $user,
                    filled($data['published_at'] ?? null) ? CarbonImmutable::parse($data['published_at']) : null,
                ))
                ->modalDescription('Ohne Datum wird sofort veröffentlicht; ein Datum in der Zukunft plant die Veröffentlichung.')
                ->schema([
                    DateTimePicker::make('published_at')
                        ->label('Veröffentlichen am')
                        ->seconds(false)
                        ->helperText('Leer lassen, um sofort zu veröffentlichen.'),
                ]),

            self::transition('unschedule', 'Planung aufheben', 'gray', Heroicon::OutlinedCalendarDays),

            self::transition('archive', 'Archivieren', 'danger', Heroicon::OutlinedArchiveBox),
        ];
    }

    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label('Status')
            ->badge()
            ->formatStateUsing(fn (PublicationStatus $state): string => $state->label())
            ->color(fn (PublicationStatus $state): string => self::statusColor($state))
            ->sortable();
    }

    public static function statusFilter(): SelectFilter
    {
        return SelectFilter::make('status')
            ->label('Status')
            ->options(collect(PublicationStatus::cases())
                ->mapWithKeys(fn (PublicationStatus $status) => [$status->value => $status->label()])
                ->all());
    }

    public static function statusColor(PublicationStatus $status): string
    {
        return match ($status) {
            PublicationStatus::Draft => 'gray',
            PublicationStatus::InReview => 'warning',
            PublicationStatus::Scheduled => 'info',
            PublicationStatus::Published => 'success',
            PublicationStatus::Archived => 'danger',
        };
    }

    /**
     * @param  (Closure(PublicationWorkflow, Model&Publishable, User, array<string, mixed>): void)|null  $run
     */
    private static function transition(string $name, string $label, string $color, Heroicon $icon, ?Closure $run = null): Action
    {
        $run ??= fn (PublicationWorkflow $workflow, Model&Publishable $record, User $user) => $workflow->{$name}($record, $user);

        return Action::make($name)
            ->label($label)
            ->color($color)
            ->icon($icon)
            ->requiresConfirmation()
            ->visible(fn ((Model&Publishable)|null $record): bool => $record !== null
                && ($user = auth()->user()) instanceof User
                && app(PublicationWorkflow::class)->allows($name, $record, $user))
            ->action(function (Action $action, Model&Publishable $record, array $data, mixed $livewire) use ($run): void {
                try {
                    $run(app(PublicationWorkflow::class), $record, auth()->user(), $data);
                } catch (InvalidTransition $e) {
                    Notification::make()
                        ->danger()
                        ->title('Aktion nicht möglich')
                        ->body($e->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Status: '.$record->status->label())
                    ->send();

                // Leave the edit page if the transition took away the user's edit rights.
                if ($livewire instanceof EditRecord && ! auth()->user()->can('update', $record)) {
                    $action->redirect($livewire::getResource()::getUrl('index'));
                }
            });
    }
}
