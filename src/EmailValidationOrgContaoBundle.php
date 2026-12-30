<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle;

use EmailValidationOrg\ContaoBundle\Api\Client;
use EmailValidationOrg\ContaoBundle\EventListener\FormListener;
use EmailValidationOrg\ContaoBundle\EventListener\MemberEmailListener;
use EmailValidationOrg\ContaoBundle\Http\CurlTransport;
use EmailValidationOrg\ContaoBundle\Store\CachePoolStore;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * The settings (`email_validation_org:` in config/config.yaml, the key from the environment) and the services. The
 * two listeners carry Contao's own attributes, so Contao finds them; the newsletter module is set in
 * contao/config/config.php.
 */
final class EmailValidationOrgContaoBundle extends AbstractBundle
{
    protected string $extensionAlias = 'email_validation_org';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('api_key')->defaultValue('%env(default::EMAIL_VALIDATION_ORG_API_KEY)%')->end()
                // any text: Settings::evRegion() reads it, also when it comes from an environment variable
                ->scalarNode('region')->defaultValue('us')->end()
                ->arrayNode('refuse')
                    ->performNoDeepMerging()
                    ->enumPrototype()->values(Policy::REFUSABLE)->end()
                    ->defaultValue(Policy::DEFAULT_REFUSED)
                ->end()
                ->booleanNode('stop_on_remove')->defaultFalse()->end()
                ->booleanNode('fail_closed')->defaultFalse()->end()
                ->integerNode('visitor_limit')->min(0)->defaultValue(Settings::DEFAULT_VISITOR_LIMIT)->end()
                ->integerNode('site_limit')->min(0)->defaultValue(Settings::DEFAULT_SITE_LIMIT)->end()
                ->booleanNode('forms')->defaultTrue()->end()
                ->booleanNode('members')->defaultTrue()->end()
                ->booleanNode('newsletter')->defaultTrue()->end()
            ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services()->defaults()->autoconfigure();
        $services->set('email_validation_org.settings', Settings::class)->args([$config]);
        $services->set('email_validation_org.logger', Logger::class)->args([service('monolog.logger.contao.error')->nullOnInvalid()]);
        $services->set('email_validation_org.transport', CurlTransport::class);
        $services->set('email_validation_org.client', Client::class)
            ->args([service('email_validation_org.settings'), service('email_validation_org.transport')]);
        $services->set('email_validation_org.store', CachePoolStore::class)->args([service('cache.app')]);
        $services->set('email_validation_org.guard', Guard::class)
            ->args([
                service('email_validation_org.settings'),
                service('email_validation_org.client'),
                service('email_validation_org.store'),
                service('email_validation_org.logger'),
                service('request_stack'),
                service('translator'),
            ])
            ->tag('kernel.reset', ['method' => 'reset'])
            ->public();
        $services->alias(Guard::class, 'email_validation_org.guard')->public();
        foreach ([FormListener::class, MemberEmailListener::class] as $listener) {
            $services->set($listener)->args([service('email_validation_org.guard')]);
        }
    }
}
