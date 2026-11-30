<?php

namespace App\Actions\Passkeys;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction as BaseConfigureCeremonyStepManagerFactoryAction;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

class ConfigureCeremonyStepManagerFactoryAction extends BaseConfigureCeremonyStepManagerFactoryAction
{
    public function execute(): CeremonyStepManagerFactory
    {
        $factory = parent::execute();

        if (config('passkeys.relying_party.id') === 'localhost') {
            $factory->setSecuredRelyingPartyId(['localhost']);
        }

        return $factory;
    }
}
