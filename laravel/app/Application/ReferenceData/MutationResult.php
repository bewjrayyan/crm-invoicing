<?php

namespace App\Application\ReferenceData;

enum MutationResult
{
    case Created;
    case Updated;
    case Unchanged;
    case Deleted;
    case Referenced;
    case DefaultCurrency;
    case TransactionsExist;
    case ExpenseReferenced;
    case DefaultProtected;
}
