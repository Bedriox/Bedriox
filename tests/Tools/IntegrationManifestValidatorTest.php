<?php

/*
 *  ____           _      _
 * | __ )  ___  __| |_ __(_) _____  __
 * |  _ \ / _ \/ _` | '__| |/ _ \ \/ /
 * | |_) |  __/ (_| | |  | | (_) >  <
 * |____/ \___|\__,_|_|  |_|\___/_/\_\
 *
 * Bedriox - Minecraft: Bedrock Edition Server Software
 * Copyright (C) 2026 Veno Ninja LLC
 *
 * Website: https://bedriox.com
 * Source: https://github.com/Bedriox/Bedriox
 *
 * SPDX-License-Identifier: GPL-3.0-only
 */

declare(strict_types=1);

namespace Bedriox\Server\Tests\Tools;

use Bedriox\Tools\IntegrationManifestValidator;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/tools/IntegrationManifestValidator.php';

final class IntegrationManifestValidatorTest extends TestCase
{
    private const string PROTOCOL_COMMIT = 'ac967a5de0948ef0b6b8ac430069f4459c9bc022';
    private const string NETHERNET_COMMIT = '258c8773b4ff1e7095576ae091f10945bbeb31ee';
    private const string DATA_COMMIT = '2b75cc671a6f6a3c143c525e86ef83f115e4b715';
    private const string RUNTIME_COMMIT = '4d5fefdd1eb1080581b54bd30c91bc5e619c8496';

    public function testExactPrivateWorkspaceFixtureIsAccepted(): void
    {
        self::assertSame([], IntegrationManifestValidator::validate(
            self::manifest(),
            self::composer(),
            self::lock(),
            '0.1.0-alpha.1',
            ['protocol' => self::PROTOCOL_COMMIT, 'nethernet' => self::NETHERNET_COMMIT, 'data' => self::DATA_COMMIT, 'runtime' => self::RUNTIME_COMMIT],
        ));
    }

    public function testRepositoryTypePathSymlinkAndVersionMappingAreExact(): void
    {
        $composer = self::composer();
        $composer['repositories'][0]['type'] = 'vcs';
        self::assertInvalid($composer, self::lock(), 'exact approved sibling path entry');

        $composer = self::composer();
        $composer['repositories'][0]['url'] = '../../outside/Protocol';
        self::assertInvalid($composer, self::lock(), 'exact approved sibling path entry');

        $composer = self::composer();
        $composer['repositories'][0]['options']['symlink'] = true;
        self::assertInvalid($composer, self::lock(), 'exact approved sibling path entry');

        $composer = self::composer();
        $composer['repositories'][0]['options']['versions']['bedriox/protocol'] = 'dev-main';
        self::assertInvalid($composer, self::lock(), 'exact approved sibling path entry');

        $composer = self::composer();
        $composer['repositories'][] = $composer['repositories'][0];
        self::assertInvalid($composer, self::lock(), 'exactly the approved component repositories');
    }

    public function testLockedPathTypeUrlVersionReferenceAndSourceAreExact(): void
    {
        $lock = self::lock();
        $lock['packages'][0]['dist']['type'] = 'zip';
        self::assertInvalid(self::composer(), $lock, 'exact approved path and reference');

        $lock = self::lock();
        $lock['packages'][0]['dist']['url'] = '../../outside/Protocol';
        self::assertInvalid(self::composer(), $lock, 'exact approved path and reference');

        $lock = self::lock();
        $lock['packages'][0]['version'] = 'dev-main';
        self::assertInvalid(self::composer(), $lock, 'lock version');

        $lock = self::lock();
        $lock['packages'][0]['dist']['reference'] = str_repeat('0', 40);
        self::assertInvalid(self::composer(), $lock, 'exact approved path and reference');

        $lock = self::lock();
        $lock['packages'][0]['source'] = ['type' => 'git', 'url' => 'https://example.invalid/repository'];
        self::assertInvalid(self::composer(), $lock, 'must not declare a source override');
    }

    public function testComponentIdentityAndUnqualifiedSupportClaimsAreRejected(): void
    {
        $manifest = self::manifest();
        $manifest['components']['protocol']['package'] = 'bedriox/nethernet';
        self::assertInvalid(self::composer(), self::lock(), 'must map to bedriox/protocol', $manifest);

        $manifest = self::manifest();
        $manifest['bedrock']['clientVersions'] = ['1.26.62'];
        self::assertInvalid(self::composer(), self::lock(), 'must match the qualified client and protocol set', $manifest);

        $manifest = self::manifest();
        $manifest['bedrock']['networkProtocols'] = [2194];
        self::assertInvalid(self::composer(), self::lock(), 'must match the qualified client and protocol set', $manifest);

        $manifest = self::manifest();
        $manifest['components']['unexpected'] = null;
        self::assertInvalid(self::composer(), self::lock(), 'component set differs', $manifest);
    }

    public function testRuntimeTargetIdentityAndIntegrityMetadataAreExact(): void
    {
        $manifest = self::manifest();
        $manifest['runtime']['manifestSchema'] = 3;
        self::assertInvalid(self::composer(), self::lock(), 'package schema must be 2', $manifest);

        $manifest = self::manifest();
        $manifest['runtime']['artifacts']['windows-x86_64']['filename'] = 'runtime.zip';
        self::assertInvalid(self::composer(), self::lock(), 'invalid filename', $manifest);

        $manifest = self::manifest();
        $manifest['runtime']['artifacts']['linux-x86_64']['sha256'] = 'invalid';
        self::assertInvalid(self::composer(), self::lock(), 'invalid sha256', $manifest);

        $manifest = self::manifest();
        $manifest['runtime']['artifacts']['windows-x86_64']['threadSafe'] = false;
        self::assertInvalid(self::composer(), self::lock(), 'thread-safety ABI', $manifest);

        $manifest = self::manifest();
        unset($manifest['runtime']['artifacts']['macos-arm64']);
        self::assertInvalid(self::composer(), self::lock(), 'qualified target set', $manifest);
    }

    /**
     * @param array<string, mixed> $composer
     * @param array<string, mixed> $lock
     * @param array<string, mixed>|null $manifest
     */
    private static function assertInvalid(array $composer, array $lock, string $message, ?array $manifest = null): void
    {
        $errors = IntegrationManifestValidator::validate(
            $manifest ?? self::manifest(),
            $composer,
            $lock,
            '0.1.0-alpha.1',
            ['protocol' => self::PROTOCOL_COMMIT, 'nethernet' => self::NETHERNET_COMMIT, 'data' => self::DATA_COMMIT, 'runtime' => self::RUNTIME_COMMIT],
        );
        self::assertNotSame([], $errors);
        self::assertStringContainsString($message, implode("\n", $errors));
    }

    /**
     * @return array{
     *   schema: int,
     *   status: string,
     *   server: string,
     *   php: string,
     *   bedrock: array{clientVersions: list<string>, networkProtocols: list<int>},
     *   components: array<string, array{package: string, version: string, commit: string}|null>,
     *   runtime: array{
     *     commit: string,
     *     manifestSchema: int,
     *     phpVersion: string,
     *     extensions: array{all: list<string>, unix: list<string>},
     *     artifacts: array<string, array{filename: string, size: int, sha256: string, manifestSha256: string, threadSafe: bool}>
     *   }
     * }
     */
    private static function manifest(): array
    {
        return [
            'schema' => 2,
            'status' => 'alpha',
            'server' => '0.1.0-alpha.1',
            'php' => '^8.4',
            'bedrock' => ['clientVersions' => ['1.26.60', '1.26.61', '1.26.65', '1.26.66'], 'networkProtocols' => [2225]],
            'components' => [
                'protocol' => ['package' => 'bedriox/protocol', 'version' => '0.1.0-alpha.1', 'commit' => self::PROTOCOL_COMMIT],
                'nethernet' => ['package' => 'bedriox/nethernet', 'version' => '0.1.0-alpha.1', 'commit' => self::NETHERNET_COMMIT],
                'data' => ['package' => 'bedriox/data', 'version' => '0.1.0-alpha.1', 'commit' => self::DATA_COMMIT],
            ],
            'runtime' => [
                'commit' => self::RUNTIME_COMMIT,
                'manifestSchema' => 2,
                'phpVersion' => '8.4.25',
                'extensions' => [
                    'all' => [
                        'Core', 'ctype', 'curl', 'date', 'dom', 'fileinfo', 'filter', 'gmp', 'hash', 'iconv', 'json',
                        'leveldb', 'libxml', 'mbstring', 'openssl', 'pcre', 'PDO', 'pdo_sqlite', 'Phar', 'random', 'Reflection',
                        'session', 'SimpleXML', 'sockets', 'sodium', 'SPL', 'sqlite3', 'standard', 'tokenizer', 'webrtc', 'xml',
                        'xmlreader', 'xmlwriter', 'Zend OPcache', 'zip', 'zlib',
                    ],
                    'unix' => ['pcntl', 'posix'],
                ],
                'artifacts' => [
                    'windows-x86_64' => self::runtimeArtifact('bedriox-runtime-windows-x86_64.zip', true),
                    'linux-x86_64' => self::runtimeArtifact('bedriox-runtime-linux-x86_64.tar.gz', false),
                    'linux-arm64' => self::runtimeArtifact('bedriox-runtime-linux-arm64.tar.gz', false),
                    'macos-arm64' => self::runtimeArtifact('bedriox-runtime-macos-arm64.tar.gz', false),
                    'macos-x86_64' => self::runtimeArtifact('bedriox-runtime-macos-x86_64.tar.gz', false),
                ],
            ],
        ];
    }

    /** @return array{filename: string, size: int, sha256: string, manifestSha256: string, threadSafe: bool} */
    private static function runtimeArtifact(string $filename, bool $threadSafe): array
    {
        return [
            'filename' => $filename,
            'size' => 1,
            'sha256' => str_repeat('a', 64),
            'manifestSha256' => str_repeat('b', 64),
            'threadSafe' => $threadSafe,
        ];
    }

    /**
     * @return array{
     *   repositories: list<array{type: string, url: string, options: array{symlink: bool, versions: array<string, string>}}>,
     *   require: array<string, string>
     * }
     */
    private static function composer(): array
    {
        return [
            'repositories' => [
                ['type' => 'path', 'url' => '../Protocol', 'options' => ['symlink' => false, 'versions' => ['bedriox/protocol' => '0.1.0-alpha.1']]],
                ['type' => 'path', 'url' => '../NetherNet', 'options' => ['symlink' => false, 'versions' => ['bedriox/nethernet' => '0.1.0-alpha.1']]],
                ['type' => 'path', 'url' => '../Data', 'options' => ['symlink' => false, 'versions' => ['bedriox/data' => '0.1.0-alpha.1']]],
            ],
            'require' => [
                'php' => '^8.4',
                'bedriox/protocol' => '0.1.0-alpha.1',
                'bedriox/nethernet' => '0.1.0-alpha.1',
                'bedriox/data' => '0.1.0-alpha.1',
            ],
        ];
    }

    /**
     * @return array{
     *   packages: list<array{
     *     name: string,
     *     version: string,
     *     dist: array{type: string, url: string, reference: string},
     *     source?: array{type: string, url: string}
     *   }>
     * }
     */
    private static function lock(): array
    {
        return ['packages' => [
            ['name' => 'bedriox/protocol', 'version' => '0.1.0-alpha.1', 'dist' => ['type' => 'path', 'url' => '../Protocol', 'reference' => self::PROTOCOL_COMMIT]],
            ['name' => 'bedriox/nethernet', 'version' => '0.1.0-alpha.1', 'dist' => ['type' => 'path', 'url' => '../NetherNet', 'reference' => self::NETHERNET_COMMIT]],
            ['name' => 'bedriox/data', 'version' => '0.1.0-alpha.1', 'dist' => ['type' => 'path', 'url' => '../Data', 'reference' => self::DATA_COMMIT]],
        ]];
    }
}
