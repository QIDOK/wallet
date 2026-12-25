<?php

declare(strict_types=1);

namespace Wallet;

enum TransactionKind: string
{
    case Transfer = 'transfer';
    case Deposit = 'deposit';
    case Withdrawal = 'withdrawal';
    case Reversal = 'reversal';
}
