<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Rules;

/** Whose Locations a Wreck may target. The values are stored in Stack atoms and sent to the client. */
enum WreckScope: string
{
    case OWN = 'own';
    case OPPONENT = 'opponent';
    case ANY = 'any';
}
