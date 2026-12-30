<?php

declare(strict_types=1);

namespace App\Domain;

/** Reads what a mail says about an order. */
interface MailReader
{
    /**
     * What the mail says; or that it is not about an order the owner waits for, that nothing usable
     * came of it, or that the reader cannot be asked now.
     *
     * @param list<string> $shops the shops of the open orders: a mail of one of them says which
     * @param list<string> $categories the owner's categories, for the guess of a product's
     */
    public function read(WaitingMail $mail, array $shops, array $categories): OrderMailFacts|NotAnOrder|ReadingFailed;
}
