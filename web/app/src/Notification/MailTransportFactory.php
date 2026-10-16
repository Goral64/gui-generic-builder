<?php

/**
 * GUI-Generic Builder
 * MailTransportFactory.php — transport poczty tworzony z bieżącej wartości mail.dsn
 * Mailer Symfony odczytuje DSN przy tworzeniu usługi (na początku żądania), więc po zmianie
 * mail.dsn w tym samym żądaniu wysyłałby jeszcze poprzednim serwerem.
 * @author Goral64
 */

namespace App\Notification;

use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;

class MailTransportFactory
{
    public function fromDsn(string $dsn): TransportInterface
    {
        return Transport::fromDsn($dsn);
    }
}
