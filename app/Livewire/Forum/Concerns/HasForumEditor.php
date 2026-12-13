<?php

namespace App\Livewire\Forum\Concerns;

use App\Forum\Editor\ForumEditor;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Filament form with the forum editor (state path data.body) for public Livewire components.
 * The component implements HasActions and HasSchemas and renders <x-filament-actions::modals />.
 *
 * @property-read Schema $form
 */
trait HasForumEditor
{
    use InteractsWithActions, InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                ForumEditor::make('body')
                    ->label('Beitrag')
                    ->placeholder('Schreib deinen Beitrag …'),
            ])
            ->statePath('data');
    }

    /** HTML of the editor; ForumHtmlCast filters it on save. */
    protected function editorHtml(): string
    {
        return (string) ($this->form->getState()['body'] ?? '');
    }

    /**
     * Runs a write action; its error on "body" appears at the editor field.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    protected function runWrite(callable $write): mixed
    {
        try {
            return $write();
        } catch (ValidationException $e) {
            $messages = [];

            foreach ($e->errors() as $key => $keyMessages) {
                $messages[$key === 'body' ? 'data.body' : $key] = $keyMessages;
            }

            throw ValidationException::withMessages($messages);
        }
    }
}
