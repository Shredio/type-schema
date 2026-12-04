<?php declare(strict_types = 1);

namespace Shredio\TypeSchema\Types;

use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use Shredio\TypeSchema\Context\TypeContext;
use WeakMap;

/**
 * @internal
 * @template T
 * @extends Type<T>
 */
final readonly class ContextType extends Type
{

	/** @var callable(TypeContext): TypeContext */
	private mixed $contextModifier;

	/**
	 * The items of a list are parsed with the same context, so the modified one is created once per list, not per item.
	 *
	 * @var WeakMap<TypeContext, TypeContext>
	 */
	private WeakMap $modifiedContexts;

	/**
	 * @param Type<T> $innerType
	 * @param callable(TypeContext): TypeContext $contextModifier must return the same context for the same input
	 */
	public function __construct(
		private Type $innerType,
		callable $contextModifier,
	)
	{
		$this->contextModifier = $contextModifier;
		$this->modifiedContexts = new WeakMap();
	}

	public function parse(mixed $valueToParse, TypeContext $context): mixed
	{
		return $this->innerType->parse($valueToParse, $this->modifiedContexts[$context] ??= ($this->contextModifier)($context));
	}

	protected function getTypeNode(TypeContext $context): TypeNode
	{
		return $this->innerType->getTypeNode($context);
	}

}
