<?php declare(strict_types = 1);

namespace Tests\Unit\Conversion;

use PHPUnit\Framework\TestCase;
use Shredio\TypeSchema\Conversion\ConversionStrategyFactory;
use Shredio\TypeSchema\Conversion\ConverterOverridingConversionStrategy;
use Shredio\TypeSchema\Conversion\Converter\Array\WrappingArrayConverter;
use Shredio\TypeSchema\Conversion\Converter\Bool\LenientBoolConverter;
use Shredio\TypeSchema\Conversion\Converter\Null\LenientNullConverter;
use Shredio\TypeSchema\Conversion\Converter\Number\LenientNumberConverter;
use Shredio\TypeSchema\Conversion\Converter\String\LenientStringConverter;
use stdClass;

final class ConverterOverridingConversionStrategyTest extends TestCase
{

	public function testWithoutConvertersEverythingIsLeftToTheInnerStrategy(): void
	{
		$strategy = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict());

		$this->assertNull($strategy->string(42));
		$this->assertNull($strategy->int('42'));
		$this->assertNull($strategy->float('1.5'));
		$this->assertNull($strategy->bool('true'));
		$this->assertFalse($strategy->null(''));
		$this->assertNull($strategy->array('value', true));

		$this->assertSame('text', $strategy->string('text'));
		$this->assertSame(42, $strategy->int(42));
		$this->assertSame(1.5, $strategy->float(1.5));
		$this->assertTrue($strategy->bool(true));
		$this->assertNull($strategy->null(null));
		$this->assertSame(['key' => 'value'], $strategy->array(['key' => 'value'], true));
	}

	public function testStringConverterOverridesOnlyStrings(): void
	{
		$strategy = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict(), stringConverter: new LenientStringConverter());

		$this->assertSame('42', $strategy->string(42));
		$this->assertNull($strategy->int('42'));
		$this->assertNull($strategy->float('1.5'));
		$this->assertNull($strategy->bool('true'));
		$this->assertFalse($strategy->null(''));
		$this->assertNull($strategy->array('value', true));
	}

	public function testIntConverterOverridesOnlyInts(): void
	{
		$strategy = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict(), intConverter: new LenientNumberConverter());

		$this->assertSame(42, $strategy->int('42'));
		$this->assertNull($strategy->float('1.5'));
		$this->assertNull($strategy->string(42));
	}

	public function testFloatConverterOverridesOnlyFloats(): void
	{
		$strategy = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict(), floatConverter: new LenientNumberConverter());

		$this->assertSame(1.5, $strategy->float('1.5'));
		$this->assertNull($strategy->int('42'));
	}

	public function testBoolConverterOverridesOnlyBools(): void
	{
		$strategy = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict(), boolConverter: new LenientBoolConverter());

		$this->assertTrue($strategy->bool('true'));
		$this->assertNull($strategy->int('42'));
	}

	public function testNullConverterOverridesOnlyNulls(): void
	{
		$strategy = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict(), nullConverter: new LenientNullConverter());

		$this->assertNull($strategy->null(''));
		$this->assertNull($strategy->string(42));
	}

	public function testArrayConverterOverridesOnlyArrays(): void
	{
		$strategy = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict(), arrayConverter: new WrappingArrayConverter());

		$this->assertSame(['value'], $strategy->array('value', true));
		$this->assertNull($strategy->string(42));
	}

	public function testObjectStrictnessIsLeftToTheInnerStrategy(): void
	{
		$strict = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::strict(), stringConverter: new LenientStringConverter());
		$lenient = new ConverterOverridingConversionStrategy(ConversionStrategyFactory::lenient(), stringConverter: new LenientStringConverter());

		$this->assertSame(ConversionStrategyFactory::strict()->isStrictForObject(stdClass::class), $strict->isStrictForObject(stdClass::class));
		$this->assertSame(ConversionStrategyFactory::lenient()->isStrictForObject(stdClass::class), $lenient->isStrictForObject(stdClass::class));
		$this->assertNotSame($strict->isStrictForObject(stdClass::class), $lenient->isStrictForObject(stdClass::class));
	}

}
