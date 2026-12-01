<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A model was about to be saved in a state the domain does not allow, such as
 * a codependency inside a confederation. Raised by model hooks so that an
 * import with bad data fails at the offending row.
 */
class DomainRuleViolation extends RuntimeException
{
}
