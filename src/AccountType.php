<?php

declare(strict_types=1);

namespace Wallet;

enum AccountType: string
{
    /**
     * Money the system holds: user balances, operator accounts.
     */
    case Asset = 'asset';

    /**
     * Money the system owes: user payable balances, payout obligations.
     */
    case Liability = 'liability';

    /**
     * Income streams: fees earned, commissions.
     */
    case Income = 'income';

    /**
     * Expense streams: provider fees, operational costs.
     */
    case Expense = 'expense';
}
