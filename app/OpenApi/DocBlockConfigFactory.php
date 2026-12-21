<?php

namespace App\OpenApi;

use L5Swagger\ConfigFactory;
use OpenApi\Analysers\AttributeAnnotationFactory;
use OpenApi\Analysers\DocBlockAnnotationFactory;
use OpenApi\Analysers\ReflectionAnalyser;

class DocBlockConfigFactory extends ConfigFactory
{
    /**
     * @return array<string, mixed>
     */
    public function documentationConfig(?string $documentation = null): array
    {
        $config = parent::documentationConfig($documentation);

        // L5-Swagger falls back to an attributes-only analyser, but the spec is written in `@OA`
        // docblocks. An analyser object in config/l5-swagger.php would break `config:cache`.
        $config['scanOptions']['analyser'] ??= new ReflectionAnalyser([
            new DocBlockAnnotationFactory(),
            new AttributeAnnotationFactory(),
        ]);

        return $config;
    }
}
