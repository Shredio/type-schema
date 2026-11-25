<?php declare(strict_types = 1);

namespace Shredio\TypeSchema\Config;

use Shredio\TypeSchema\Conversion\ConversionStrategy;
use Shredio\TypeSchema\Mapper\ClassMapperProvider;

readonly class TypeConfig
{

	/**
	 * @param array<class-string, object> $options
	 * @param array<array-key, ConversionStrategy> $keyConversionStrategies conversion strategies of single keys of the
	 *     outermost array shape; the values under the other keys and the shapes nested in it use $conversionStrategy
	 */
	public function __construct(
		public ?ConversionStrategy $conversionStrategy = null,
		public ?ClassMapperProvider $classMapperProvider = null,
		public array $options = [],
		public array $keyConversionStrategies = [],
	)
	{
	}

	/**
	 * @param list<object> $options
	 * @return array<class-string, object>
	 */
	public static function buildOptions(array $options): array
	{
		$return = [];
		foreach ($options as $option) {
			$return[$option::class] = $option;
		}
		return $return;
	}

	public function withConversionStrategy(?ConversionStrategy $conversionStrategy): TypeConfig
	{
		return new self(
			$conversionStrategy,
			$this->classMapperProvider,
			$this->options,
			$this->keyConversionStrategies,
		);
	}

	public function withObjectMapperProvider(?ClassMapperProvider $objectMapperProvider): TypeConfig
	{
		return new self(
			$this->conversionStrategy,
			$objectMapperProvider,
			$this->options,
			$this->keyConversionStrategies,
		);
	}

	public function withOption(object $option): TypeConfig
	{
		$options = $this->options;
		$options[$option::class] = $option;

		return new self(
			$this->conversionStrategy,
			$this->classMapperProvider,
			$options,
			$this->keyConversionStrategies,
		);
	}

	/**
	 * @param array<array-key, ConversionStrategy> $keyConversionStrategies
	 */
	public function withKeyConversionStrategies(array $keyConversionStrategies): TypeConfig
	{
		return new self(
			$this->conversionStrategy,
			$this->classMapperProvider,
			$this->options,
			$keyConversionStrategies,
		);
	}

}
