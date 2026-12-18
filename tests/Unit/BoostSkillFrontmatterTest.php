<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

$skillRoot = dirname(__DIR__, 2).'/resources/boost/skills';

$skillFiles = glob($skillRoot.'/*/SKILL.md') ?: [];

it('ships at least one Boost skill', function () use ($skillFiles): void {
    expect($skillFiles)->not->toBeEmpty();
});

it('has valid YAML frontmatter with a name and description', function (string $path): void {
    $contents = (string) file_get_contents($path);

    expect(preg_match('/\A---\R(.*?)\R---\R/s', $contents, $matches))->toBe(1, 'frontmatter block missing');

    $frontmatter = Yaml::parse($matches[1]);

    expect($frontmatter)->toBeArray()
        ->and($frontmatter['name'] ?? null)->toBe(basename(dirname($path)))
        ->and($frontmatter['description'] ?? null)->toBeString()->not->toBeEmpty();
})->with($skillFiles);
