<?php

namespace App\Documents;

use DomainException;

/** Image reçue que l'on ne peut pas garder : illisible, trop grande, ou signature vide. Rien n'est enregistré. */
class UnreadableImage extends DomainException {}
