<?php declare(strict_types = 1);

namespace Shredio\TypeSchema\Conversion;

use Shredio\TypeSchema\Conversion\Converter\Array\ArrayConverter;
use Shredio\TypeSchema\Conversion\Converter\Bool\BoolConverter;
use Shredio\TypeSchema\Conversion\Converter\Null\NullConverter;
use Shredio\TypeSchema\Conversion\Converter\Number\NumberConverter;
use Shredio\TypeSchema\Conversion\Converter\String\StringConverter;

/**
 * Converts with the given converters and leaves everything without its own converter to the inner strategy.
 */
final readonly class ConverterOverridingConversionStrategy extends ConversionStrategyDecorator
{

	public function __construct(
		ConversionStrategy $inner,
		private ?StringConverter $stringConverter = null,
		private ?NumberConverter $intConverter = null,
		private ?NumberConverter $floatConverter = null,
		private ?BoolConverter $boolConverter = null,
		private ?NullConverter $nullConverter = null,
		private ?ArrayConverter $arrayConverter = null,
	)
	{
		parent::__construct($inner);
	}

	public function string(mixed $value): ?string
	{
		return $this->stringConverter === null ? $this->inner->string($value) : $this->stringConverter->string($value);
	}

	public function int(mixed $value): ?int
	{
		return $this->intConverter === null ? $this->inner->int($value) : $this->intConverter->int($value);
	}

	public function float(mixed $value): ?float
	{
		return $this->floatConverter === null ? $this->inner->float($value) : $this->floatConverter->float($value);
	}

	public function bool(mixed $value): ?bool
	{
		return $this->boolConverter === null ? $this->inner->bool($value) : $this->boolConverter->bool($value);
	}

	public function null(mixed $value): null|false
	{
		return $this->nullConverter === null ? $this->inner->null($value) : $this->nullConverter->null($value);
	}

	public function array(mixed $value, bool $preserveKeys): ?array
	{
		return $this->arrayConverter === null
			? $this->inner->array($value, $preserveKeys)
			: $this->arrayConverter->array($value, $preserveKeys);
	}

}
