<?php declare(strict_types = 1);

namespace Shredio\TypeSchema\Context;

use Shredio\TypeSchema\Conversion\ConversionStrategy;
use Shredio\TypeSchema\Mapper\ClassMapperProvider;

final readonly class TypeContext
{

	/**
	 * @param array<class-string, object> $options
	 * @param array<array-key, ConversionStrategy> $keyConversionStrategies conversion strategies of single keys of the
	 *     next array shape, which hands its values a context without them
	 */
	public function __construct(
		public ConversionStrategy $conversionStrategy,
		public ClassMapperProvider $classMapperProvider,
		private array $options = [],
		public bool $collectErrors = false,
		public array $keyConversionStrategies = [],
	)
	{
	}

	public function withConversionStrategy(ConversionStrategy $conversionStrategy): TypeContext
	{
		return new self(
			$conversionStrategy,
			$this->classMapperProvider,
			$this->options,
			$this->collectErrors,
			$this->keyConversionStrategies,
		);
	}

	public function withClassMapperProvider(ClassMapperProvider $classMapperProvider): TypeContext
	{
		return new self(
			$this->conversionStrategy,
			$classMapperProvider,
			$this->options,
			$this->collectErrors,
			$this->keyConversionStrategies,
		);
	}

	public function withoutKeyConversionStrategies(): TypeContext
	{
		if ($this->keyConversionStrategies === []) {
			return $this;
		}

		return new self(
			$this->conversionStrategy,
			$this->classMapperProvider,
			$this->options,
			$this->collectErrors,
		);
	}

	/**
	 * Contexts of the keys that have their own conversion strategy, each of them without the key strategies.
	 *
	 * @return array<array-key, TypeContext>
	 */
	public function createKeyContexts(): array
	{
		$contexts = [];
		foreach ($this->keyConversionStrategies as $key => $conversionStrategy) {
			$contexts[$key] = new self(
				$conversionStrategy,
				$this->classMapperProvider,
				$this->options,
				$this->collectErrors,
			);
		}

		return $contexts;
	}

	/**
	 * @template TOption of object
	 * @param class-string<TOption> $className
	 * @return TOption|null
	 */
	public function getOption(string $className): ?object
	{
		/** @var TOption|null */
		return $this->options[$className] ?? null;
	}

}
