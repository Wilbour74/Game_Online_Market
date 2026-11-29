<?php

namespace App\Exceptions;

/**
 * L'API répond toujours HTTP 429 après plusieurs essais espacés : elle limite
 * nos requêtes. Le service n'est pas en panne, il demande d'attendre.
 */
class ExternalServiceRateLimited extends ExternalServiceUnavailable {}
