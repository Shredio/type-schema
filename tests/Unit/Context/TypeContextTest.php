<?php declare(strict_types = 1);

namespace Tests\Unit\Context;

use PHPUnit\Framework\TestCase;
use Shredio\TypeSchema\Context\TypeContext;
use Shredio\TypeSchema\Conversion\ConversionStrategyFactory;
use Shredio\TypeSchema\Mapper\RegistryClassMapperProvider;
use stdClass;

final class TypeContextTest extends TestCase
{

	public function testDoesNotCollectErrorsAndHasNoKeyConversionStrategiesByDefault(): void
	{
		$context = new TypeContext(ConversionStrategyFactory::strict(), new RegistryClassMapperProvider([]));

		$this->assertFalse($context->collectErrors);
		$this->assertSame([], $context->keyConversionStrategies);
		$this->assertSame([], $context->createKeyContexts());
		$this->assertSame($context, $context->withoutKeyConversionStrategies());
	}

	public function testWithersKeepOtherSettings(): void
	{
		$option = new stdClass();
		$keyConversionStrategies = ['id' => ConversionStrategyFactory::lenient()];
		$provider = new RegistryClassMapperProvider([]);
		$context = new TypeContext(ConversionStrategyFactory::strict(), $provider, [stdClass::class => $option], true, $keyConversionStrategies);

		$withStrategy = $context->withConversionStrategy(ConversionStrategyFactory::lenient());
		$this->assertSame(ConversionStrategyFactory::lenient(), $withStrategy->conversionStrategy);
		$this->assertSame($provider, $withStrategy->classMapperProvider);
		$this->assertSame($keyConversionStrategies, $withStrategy->keyConversionStrategies);
		$this->assertSame($option, $withStrategy->getOption(stdClass::class));
		$this->assertTrue($withStrategy->collectErrors);

		$otherProvider = new RegistryClassMapperProvider([]);
		$withProvider = $context->withClassMapperProvider($otherProvider);
		$this->assertSame(ConversionStrategyFactory::strict(), $withProvider->conversionStrategy);
		$this->assertSame($otherProvider, $withProvider->classMapperProvider);
		$this->assertSame($keyConversionStrategies, $withProvider->keyConversionStrategies);
		$this->assertSame($option, $withProvider->getOption(stdClass::class));
		$this->assertTrue($withProvider->collectErrors);
	}

	public function testGetOptionReturnsNullForMissingOption(): void
	{
		$context = new TypeContext(ConversionStrategyFactory::strict(), new RegistryClassMapperProvider([]));

		$this->assertNull($context->getOption(stdClass::class));
	}

	public function testWithoutKeyConversionStrategiesKeepsOtherSettings(): void
	{
		$option = new stdClass();
		$provider = new RegistryClassMapperProvider([]);
		$context = new TypeContext(
			ConversionStrategyFactory::strict(),
			$provider,
			[stdClass::class => $option],
			true,
			['id' => ConversionStrategyFactory::lenient()],
		);

		$withoutKeyStrategies = $context->withoutKeyConversionStrategies();

		$this->assertNotSame($context, $withoutKeyStrategies);
		$this->assertSame([], $withoutKeyStrategies->keyConversionStrategies);
		$this->assertSame(ConversionStrategyFactory::strict(), $withoutKeyStrategies->conversionStrategy);
		$this->assertSame($provider, $withoutKeyStrategies->classMapperProvider);
		$this->assertSame($option, $withoutKeyStrategies->getOption(stdClass::class));
		$this->assertTrue($withoutKeyStrategies->collectErrors);
	}

	public function testKeyContextsUseTheKeyStrategyAndKeepOtherSettings(): void
	{
		$option = new stdClass();
		$provider = new RegistryClassMapperProvider([]);
		$context = new TypeContext(
			ConversionStrategyFactory::strict(),
			$provider,
			[stdClass::class => $option],
			true,
			['lenient' => ConversionStrategyFactory::lenient(), 5 => ConversionStrategyFactory::json()],
		);

		$keyContexts = $context->createKeyContexts();

		$this->assertSame(['lenient', 5], array_keys($keyContexts));
		$this->assertSame(ConversionStrategyFactory::lenient(), $keyContexts['lenient']->conversionStrategy);
		$this->assertSame(ConversionStrategyFactory::json(), $keyContexts[5]->conversionStrategy);

		foreach ($keyContexts as $keyContext) {
			$this->assertSame([], $keyContext->keyConversionStrategies);
			$this->assertSame($provider, $keyContext->classMapperProvider);
			$this->assertSame($option, $keyContext->getOption(stdClass::class));
			$this->assertTrue($keyContext->collectErrors);
		}
	}

}
