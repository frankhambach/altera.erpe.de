<?php

namespace App\Exceptions;

use RuntimeException;

/** A topology file cannot be used, or does not belong with the others. */
class InvalidTopology extends RuntimeException {}
