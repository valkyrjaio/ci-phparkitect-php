<?php

declare(strict_types=1);

/*
 * This file is part of the Valkyrja PHPArkitect package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Valkyrja\Arkitect\Tests\Unit;

use Arkitect\Analyzer\ClassDescriptionBuilder;
use Arkitect\CLI\Config;
use Arkitect\Rules\Violations;
use PHPUnit\Framework\Attributes\DataProvider;
use Valkyrja\Application\Provider\Contract\ComponentProviderContract;
use Valkyrja\Arkitect\Rules;
use Valkyrja\Arkitect\Tests\Abstract\ArkitectTestCase;
use Valkyrja\Container\Provider\Contract\ServiceProviderContract;

use function str_contains;

final class RulesTest extends ArkitectTestCase
{
    /** @var non-empty-string */
    private const string NAME_REASON = 'All component providers should be named appropriately';

    /** @var non-empty-string */
    private const string NAMESPACE_REASON = 'All component providers should exist in an appropriate namespace';

    /**
     * @return array<string, array{contract: non-empty-string}>
     */
    public static function provideComponentProviderContracts(): array
    {
        return [
            'shared' => ['contract' => ComponentProviderContract::class],
            'http'   => ['contract' => 'Valkyrja\\Http\\Application\\Provider\\Contract\\ComponentProviderContract'],
            'cli'    => ['contract' => 'Valkyrja\\Cli\\Application\\Provider\\Contract\\ComponentProviderContract'],
            'grpc'   => ['contract' => 'Valkyrja\\Grpc\\Application\\Provider\\Contract\\ComponentProviderContract'],
            'queue'  => ['contract' => 'Valkyrja\\Queue\\Application\\Provider\\Contract\\ComponentProviderContract'],
        ];
    }

    /**
     * @return array<string, array{contract: non-empty-string}>
     */
    public static function provideOtherContracts(): array
    {
        return [
            'service provider'            => ['contract' => ServiceProviderContract::class],
            'outside an Application'      => ['contract' => 'Acme\\Plugin\\Contract\\ComponentProviderContract'],
            'segment ends in Application' => ['contract' => 'App\\MyApplication\\Provider\\Contract\\ComponentProviderContract'],
        ];
    }

    /**
     * Count the violations that the source rules report for one reason.
     */
    private static function countViolations(string $fqcn, string $contract, string $reason): int
    {
        $class = new ClassDescriptionBuilder()
            ->setClassName($fqcn)
            ->setFilePath('/src/Provider.php')
            ->addInterface($contract, 1)
            ->build();

        $config = new Config();

        Rules::getRules(srcDir: __DIR__, testsDir: __DIR__)($config);

        $violations = new Violations();

        foreach ($config->getClassSetRules()[0]->getRules() as $rule) {
            $rule->check($class, $violations);
        }

        $count = 0;

        foreach ($violations->toArray() as $violation) {
            if (str_contains($violation->getError(), $reason)) {
                $count++;
            }
        }

        return $count;
    }

    public function testGetRulesReturnsCallable(): void
    {
        self::assertIsCallable(Rules::getRules('src', 'tests'));
    }

    public function testGetRulesAddsSrcAndTestClassSets(): void
    {
        $config = new Config();

        $closure = Rules::getRules('src', 'tests');
        $closure($config);

        // One class set of rules for src, one for tests.
        self::assertCount(2, $config->getClassSetRules());
    }

    #[DataProvider('provideComponentProviderContracts')]
    public function testAComponentProviderWithAnotherNameIsReported(string $contract): void
    {
        self::assertSame(1, self::countViolations('App\\Http\\Provider\\AppHttpProvider', $contract, self::NAME_REASON));
    }

    #[DataProvider('provideComponentProviderContracts')]
    public function testAComponentProviderOutsideAProviderNamespaceIsReported(string $contract): void
    {
        self::assertSame(1, self::countViolations('App\\Http\\AppHttpComponentProvider', $contract, self::NAMESPACE_REASON));
    }

    #[DataProvider('provideComponentProviderContracts')]
    public function testAComponentProviderThatFollowsTheRulesIsNotReported(string $contract): void
    {
        $fqcn = 'App\\Http\\Provider\\AppHttpComponentProvider';

        self::assertSame(0, self::countViolations($fqcn, $contract, self::NAME_REASON));
        self::assertSame(0, self::countViolations($fqcn, $contract, self::NAMESPACE_REASON));
    }

    #[DataProvider('provideOtherContracts')]
    public function testAnotherContractIsNotAComponentProviderContract(string $contract): void
    {
        self::assertSame(0, self::countViolations('App\\Http\\AppHttpServiceProvider', $contract, self::NAME_REASON));
        self::assertSame(0, self::countViolations('App\\Http\\AppHttpServiceProvider', $contract, self::NAMESPACE_REASON));
    }
}
