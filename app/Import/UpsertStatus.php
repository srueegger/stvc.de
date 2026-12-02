<?php

namespace App\Import;

enum UpsertStatus
{
    case Created;
    case Updated;
    case Unchanged;
    case Deleted;
    case Skipped;
    case Failed;
}
