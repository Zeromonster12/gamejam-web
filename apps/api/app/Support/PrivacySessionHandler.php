<?php

namespace App\Support;

use Illuminate\Session\DatabaseSessionHandler;

class PrivacySessionHandler extends DatabaseSessionHandler
{
    protected function addRequestInformation(&$payload)
    {
        $payload['ip_address'] = null;
        $payload['user_agent'] = null;

        return $this;
    }
}
