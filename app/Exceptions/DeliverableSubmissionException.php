<?php

namespace App\Exceptions;

use DomainException;

class DeliverableSubmissionException extends DomainException
{
    public const string ALREADY_VALIDATED = 'DELIVERABLE_ALREADY_VALIDATED';

    public const string MAX_ATTEMPTS_REACHED = 'DELIVERABLE_MAX_ATTEMPTS_REACHED';

    public const string DEFINITION_NOT_ALLOWED = 'DELIVERABLE_DEFINITION_NOT_ALLOWED';

    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function alreadyValidated(string $deliverableName): self
    {
        return new self(
            self::ALREADY_VALIDATED,
            "Le livrable « {$deliverableName} » est déjà validé et ne peut plus recevoir de nouveau dépôt.",
        );
    }

    public static function maxAttemptsReached(string $deliverableName, int $maxAttempts): self
    {
        return new self(
            self::MAX_ATTEMPTS_REACHED,
            "Le nombre maximal de tentatives ({$maxAttempts}) a été atteint pour le livrable « {$deliverableName} ».",
        );
    }

    public static function definitionNotAllowed(string $deliverableName): self
    {
        return new self(
            self::DEFINITION_NOT_ALLOWED,
            "Le livrable « {$deliverableName} » ne correspond pas à votre parcours entrepreneur actif.",
        );
    }
}
