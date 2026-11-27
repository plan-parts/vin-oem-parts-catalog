<?php

namespace PlanParts\VinOemCatalog\Exceptions;

/** The session expired (3 h after the last request, 24 h at most) or is not yours: start a new one. */
class SessionNotFoundException extends ApiException {}
