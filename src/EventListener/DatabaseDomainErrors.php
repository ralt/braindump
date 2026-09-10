<?php

declare(strict_types=1);

namespace App\EventListener;

use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

#[AsEventListener(event: 'kernel.exception', priority: 10)]
final class DatabaseDomainErrors
{
    public function __invoke(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        if (!$error instanceof DriverException) { return; }
        $response = match ($error->getSQLState()) {
            'P0002' => [404, 'Resource not found'],
            '28000' => [401, 'Session expired or revoked'],
            '22023', '22P02' => [400, 'Invalid request'],
            '55000' => [409, 'Operation conflicts with the current state'],
            '23505' => [409, 'Request conflicts with existing data'],
            default => null,
        };
        if ($response !== null) {
            $event->setResponse(new JsonResponse(['error' => $response[1]], $response[0]));
        }
    }
}
