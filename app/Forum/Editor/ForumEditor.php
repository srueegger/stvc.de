<?php

namespace App\Forum\Editor;

use Filament\Forms\Components\RichEditor;

/**
 * Rich editor for forum posts (public site). Only formatting ForumHtml keeps; images
 * only by https URL (ImageUrlPlugin), no uploads. The saved HTML passes ForumHtmlCast.
 */
class ForumEditor
{
    public const TOOLBAR = [
        ['bold', 'italic', 'underline', 'strike'],
        ['bulletList', 'orderedList', 'blockquote'],
        ['link', 'code', 'codeBlock', ImageUrlPlugin::TOOL],
        ['undo', 'redo'],
    ];

    public static function make(string $name): RichEditor
    {
        return RichEditor::make($name)
            ->plugins([ImageUrlPlugin::make()])
            ->toolbarButtons(self::TOOLBAR)
            ->floatingToolbars([])
            ->fileAttachments(false)
            ->linkProtocols(['http', 'https', 'mailto']);
    }
}
