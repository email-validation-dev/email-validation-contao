<?php

// The newsletter bundle's subscribe module, with our check after its own rules; another extension's class stays as it is.
if (($GLOBALS['FE_MOD']['newsletter']['subscribe'] ?? null) === 'Contao\ModuleSubscribe') {
    $GLOBALS['FE_MOD']['newsletter']['subscribe'] = 'EmailValidationOrg\ContaoBundle\Module\SubscribeModule';
}
