<?php

namespace App\Hotel;

use DomainException;

/** Règle de l'hôtel non respectée. Le message est écrit pour le patron : l'écran l'affiche tel quel. */
class HotelRuleException extends DomainException {}
