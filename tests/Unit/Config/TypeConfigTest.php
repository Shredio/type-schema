<?php declare(strict_types = 1);

namespace Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Shredio\TypeSchema\Config\TypeConfig;
use Shredio\TypeSchema\Conversion\ConversionStrategyFactory;
use Shredio\TypeSchema\Mapper\Options\DateTimeOptions;
use Shredio\TypeSchema\Mapper\RegistryClassMapperProvider;
use stdClass;

final class TypeConfigTest extends TestCase
{

	public function testIsEmptyByDefault(): void
	{
		$config = new TypeConfig();

		$this->assertNull($config->conversionStrategy);
		$this->assertNull($config->classMapperProvider);
		$this->assertSame([], $config->options);
		$this->assertSame([], $config->keyConversionStrategies);
	}

	public function testBuildOptionsIndexesOptionsByClass(): void
	{
		$option = new stdClass();
		$dateTimeOptions = new DateTimeOptions();

		$this->assertSame(
			[stdClass::class => $option, DateTimeOptions::class => $dateTimeOptions],
			TypeConfig::buildOptions([$option, $dateTimeOptions]),
		);
	}

	public function testWithersChangeOnlyTheirSetting(): void
	{
		$option = new stdClass();
		$provider = new RegistryClassMapperProvider([]);
		$keyConversionStrategies = ['id' => ConversionStrategyFactory::lenient()];
		$config = new TypeConfig(ConversionStrategyFactory::strict(), $provider, [stdClass::class => $option], $keyConversionStrategies);

		$withStrategy = $config->withConversionStrategy(ConversionStrategyFactory::json());
		$this->assertSame(ConversionStrategyFactory::json(), $withStrategy->conversionStrategy);
		$this->assertSame($provider, $withStrategy->classMapperProvider);
		$this->assertSame([stdClass::class => $option], $withStrategy->options);
		$this->assertSame($keyConversionStrategies, $withStrategy->keyConversionStrategies);

		$otherProvider = new RegistryClassMapperProvider([]);
		$withProvider = $config->withObjectMapperProvider($otherProvider);
		$this->assertSame(ConversionStrategyFactory::strict(), $withProvider->conversionStrategy);
		$this->assertSame($otherProvider, $withProvider->classMapperProvider);
		$this->assertSame([stdClass::class => $option], $withProvider->options);
		$this->assertSame($keyConversionStrategies, $withProvider->keyConversionStrategies);

		$dateTimeOptions = new DateTimeOptions();
		$withOption = $config->withOption($dateTimeOptions);
		$this->assertSame(ConversionStrategyFactory::strict(), $withOption->conversionStrategy);
		$this->assertSame($provider, $withOption->classMapperProvider);
		$this->assertSame([stdClass::class => $option, DateTimeOptions::class => $dateTimeOptions], $withOption->options);
		$this->assertSame($keyConversionStrategies, $withOption->keyConversionStrategies);

		$otherKeyConversionStrategies = ['slug' => ConversionStrategyFactory::json()];
		$withKeyStrategies = $config->withKeyConversionStrategies($otherKeyConversionStrategies);
		$this->assertSame(ConversionStrategyFactory::strict(), $withKeyStrategies->conversionStrategy);
		$this->assertSame($provider, $withKeyStrategies->classMapperProvider);
		$this->assertSame([stdClass::class => $option], $withKeyStrategies->options);
		$this->assertSame($otherKeyConversionStrategies, $withKeyStrategies->keyConversionStrategies);

		$this->assertSame($keyConversionStrategies, $config->keyConversionStrategies);
	}

}
