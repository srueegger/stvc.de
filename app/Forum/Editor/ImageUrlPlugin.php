<?php

namespace App\Forum\Editor;

use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * Toolbar tool "Bild (URL)": a dialog asks for an https address and an alternative text
 * and inserts the image with the editor's built-in image node. Nothing is uploaded.
 */
class ImageUrlPlugin implements RichContentPlugin
{
    public const TOOL = 'imageUrl';

    public const URL_MESSAGE = 'Bitte gib eine Bildadresse mit https:// ein.';

    public static function make(): static
    {
        return app(static::class);
    }

    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make(self::TOOL)
                ->label('Bild (URL)')
                ->action()
                ->icon(Heroicon::Photo),
        ];
    }

    public function getEditorActions(): array
    {
        return [
            Action::make(self::TOOL)
                ->label('Bild (URL)')
                ->modalHeading('Bild einfügen')
                ->modalSubmitActionLabel('Einfügen')
                ->modalWidth(Width::Large)
                ->schema([
                    TextInput::make('url')
                        ->label('Bildadresse')
                        ->placeholder('https://')
                        ->inputMode('url')
                        ->required()
                        ->maxLength(2000)
                        ->rule('regex:#^https://[^/\s]+\S*$#i')
                        ->validationMessages([
                            'required' => self::URL_MESSAGE,
                            'regex' => self::URL_MESSAGE,
                        ]),
                    TextInput::make('alt')
                        ->label('Alternativtext')
                        ->helperText('Beschreibt das Bild für Menschen, die es nicht sehen.')
                        ->maxLength(255),
                ])
                ->action(function (array $arguments, array $data, RichEditor $component): void {
                    $component->runCommands(
                        [
                            EditorCommand::make('insertContent', arguments: [[
                                'type' => 'image',
                                'attrs' => [
                                    'src' => trim((string) $data['url']),
                                    // Without a text the image counts as decoration (alt="").
                                    'alt' => trim((string) ($data['alt'] ?? '')),
                                ],
                            ]]),
                        ],
                        editorSelection: $arguments['editorSelection'] ?? null,
                    );
                }),
        ];
    }
}
