<?php

namespace App\Import\Importers;

use App\Forum\Legacy\LegacyForumText;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\MemberWarning;
use Illuminate\Support\Facades\DB;

/**
 * stvc.users_delikte → MemberWarning, one warning per row. Warnings of nicknames without
 * account are skipped (counted, one warning per nickname); a moderator without account is
 * kept as issued_by_name. gueltig '1' = active. Warnings are not edited in the new system,
 * so every run brings them up to date.
 */
class WarningImporter extends Importer
{
    public const SOURCE = 'stvc.users_delikte';

    public function key(): string
    {
        return 'warnings';
    }

    public function run(ImportReport $report): void
    {
        $unresolved = [];

        foreach (DB::connection(MemberImporter::CONNECTION)->table('users_delikte')->lazyById() as $row) {
            $user = LegacyNickname::resolve((string) $row->nickname);

            if ($user === null) {
                $name = LegacyForumText::decode($row->nickname);
                $unresolved[$name] = ($unresolved[$name] ?? 0) + 1;
                $report->skipped($this->key(), 'nickname_unbekannt');

                continue;
            }

            $moderator = LegacyNickname::resolve((string) $row->moderator);
            $level = (int) $row->stufe;

            if ($level < MemberWarning::MIN_LEVEL || $level > MemberWarning::MAX_LEVEL) {
                $report->warn($this->key(), "users_delikte:{$row->id}", "stufe {$level} ausserhalb 1–5, begrenzt");
                $level = max(MemberWarning::MIN_LEVEL, min(MemberWarning::MAX_LEVEL, $level));
            }

            $this->upsertByLegacy(MemberWarning::class, self::SOURCE, $row->id, fn (MemberWarning $warning) => $warning->forceFill([
                'user_id' => $user->id,
                'issued_by_id' => $moderator?->id,
                'issued_by_name' => $moderator === null ? (LegacyForumText::decode($row->moderator) ?: null) : null,
                'post_id' => null,
                'level' => $level,
                'reason' => mb_substr(LegacyForumText::decode($row->begruendung), 0, 255),
                'is_active' => (string) $row->gueltig === '1',
                'issued_at' => ForumThreadImporter::time($row->zeit) ?? now()->format('Y-m-d H:i:s'),
            ]));
        }

        $this->warnUnresolvedNicknames($report, $unresolved, 'Verwarnungen');
    }
}
