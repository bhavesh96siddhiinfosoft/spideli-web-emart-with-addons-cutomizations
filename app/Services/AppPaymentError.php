<?php

namespace App\Services;

/** F102: an answer of the app payments API that is an error: HTTP status, code (APP-SPEC-F102 §6), extra fields. */
class AppPaymentError extends \RuntimeException
{
    public $httpStatus;
    public $errorCode;
    public $extra;

    public function __construct($httpStatus, $errorCode, array $extra = [])
    {
        parent::__construct($errorCode);
        $this->httpStatus = (int)$httpStatus;
        $this->errorCode = (string)$errorCode;
        $this->extra = $extra;
    }
}
