<?php

namespace App\Support;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

/**
 * WebAuthn ceremony settings. Passkeys require HTTPS; browsers also treat
 * http://localhost as secure, so local development may use it.
 */
class PasskeyCeremonyFactory extends ConfigureCeremonyStepManagerFactoryAction
{
    public function execute(): CeremonyStepManagerFactory
    {
        $factory = parent::execute();
        if (app()->environment('local', 'testing')) {
            $factory->setSecuredRelyingPartyId(['localhost']);
        }

        return $factory;
    }
}
