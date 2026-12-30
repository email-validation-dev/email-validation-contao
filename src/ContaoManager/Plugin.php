<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use EmailValidationOrg\ContaoBundle\EmailValidationOrgContaoBundle;

/** Registers the bundle in Contao's managed edition, after the newsletter bundle whose module it extends. */
final class Plugin implements BundlePluginInterface
{
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(EmailValidationOrgContaoBundle::class)
                ->setLoadAfter([ContaoCoreBundle::class, 'Contao\NewsletterBundle\ContaoNewsletterBundle']),
        ];
    }
}
