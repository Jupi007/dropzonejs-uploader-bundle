<?php

declare(strict_types=1);

namespace Jupi\DropzoneJsUploaderBundle;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class JupiDropzoneJsUploaderBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $definition->rootNode();

        $options = $rootNode->children();

        $options->scalarNode('temp_dir')
            ->info('Where the chunks are assembled, the system temp dir by default. It must be shared between all the servers handling the uploads.')
            ->defaultNull();

        $options->integerNode('upload_ttl')
            ->info('Seconds after which the interrupted uploads are removed from the temp dir, 0 to keep them.')
            ->defaultValue(86400)
            ->min(0);

        $options->scalarNode('param_name')
            ->info('The "paramName" option of Dropzone.js. Can be overridden by the attribute.')
            ->defaultValue('file')
            ->cannotBeEmpty();

        $options->integerNode('max_file_size')
            ->info('In bytes, unlimited by default. Can be overridden by the attribute.')
            ->defaultNull()
            ->min(1);
    }

    /**
     * @param array{temp_dir: string|null, upload_ttl: int, param_name: string, max_file_size: int|null} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        foreach ($config as $name => $value) {
            $builder->setParameter('jupi_dropzone_js_uploader.'.$name, $value);
        }

        $container->import('../config/services.php');
    }
}
