<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle\Module;

use Contao\ModuleSubscribe;
use Contao\System;
use Contao\Widget;
use EmailValidationOrg\ContaoBundle\Guard;

/**
 * The newsletter bundle's module "Subscribe" (contao/config/config.php puts this class in its place). The address is
 * checked once the module's own rules have passed, the captcha and "already subscribed" among them, and before the
 * recipient is stored and the confirmation mail goes out.
 */
class SubscribeModule extends ModuleSubscribe
{
    protected function validateForm(Widget|null $objWidget = null)
    {
        $submitted = parent::validateForm($objWidget);
        if (!is_array($submitted) || !is_string($submitted[0] ?? null)) {
            return $submitted;
        }
        $refusal = System::getContainer()->get(Guard::class)->refusal($submitted[0], 'newsletter');
        if ($refusal === null) {
            return $submitted;
        }
        $this->Template->mclass = 'error';
        $this->Template->message = $refusal;
        return false;
    }
}
