<?php declare(strict_types = 1);

namespace Tests\Unit\Types;

use Shredio\TypeSchema\Config\TypeConfig;
use Shredio\TypeSchema\Context\TypeContext;
use Shredio\TypeSchema\Conversion\ConversionStrategyFactory;
use Shredio\TypeSchema\Result\Failure;
use Shredio\TypeSchema\Result\Success;
use Shredio\TypeSchema\Types\ContextType;
use Shredio\TypeSchema\TypeSchema;
use Tests\TestCase;

final class ContextTypeTest extends TestCase
{

	public function testInnerTypeIsParsedWithTheModifiedContext(): void
	{
		$type = new ContextType(
			TypeSchema::get()->int(),
			static fn (TypeContext $context): TypeContext => $context->withConversionStrategy(ConversionStrategyFactory::lenient()),
		);

		$result = $this->getProcessor()->parse('5', $type, new TypeConfig(ConversionStrategyFactory::strict()));

		$this->assertInstanceOf(Success::class, $result);
		$this->assertSame(5, $result->value);
	}

	public function testContextIsModifiedOncePerIncomingContext(): void
	{
		$t = TypeSchema::get();
		$modifierCalls = 0;
		$type = $t->list(new ContextType(
			$t->int(),
			static function (TypeContext $context) use (&$modifierCalls): TypeContext {
				$modifierCalls++;

				return $context->withConversionStrategy(ConversionStrategyFactory::lenient());
			},
		));

		$result = $this->getProcessor()->parse(['1', '2', '3'], $type, new TypeConfig(ConversionStrategyFactory::strict()));
		$this->assertInstanceOf(Success::class, $result);
		$this->assertSame([1, 2, 3], $result->value);
		$this->assertSame(1, $modifierCalls);

		$this->getProcessor()->parse(['4', '5'], $type, new TypeConfig(ConversionStrategyFactory::strict()));
		$this->assertSame(2, $modifierCalls);
	}

	public function testFailureOfTheInnerTypeIsReturned(): void
	{
		$type = new ContextType(TypeSchema::get()->int(), static fn (TypeContext $context): TypeContext => $context);

		$this->assertInstanceOf(Failure::class, $this->getProcessor()->parse('x', $type));
	}

}
