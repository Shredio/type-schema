<?php declare(strict_types = 1);

namespace Shredio\TypeSchema\Validation\TypeSystem;

use BackedEnum;
use Generator;
use LogicException;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprFalseNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprFloatNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprIntegerNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprNullNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprTrueNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ExtendsTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ImplementsTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TemplateTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\CallableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IntersectionTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ObjectShapeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use Traversable;

final class TypeNodeHelper
{

	private const array UserSafeTypes = [
		'int' => true,
		'string' => true,
		'float' => true,
		'bool' => true,
		'array' => true,
		'null' => true,
	];

	private const array SimplifiedTypes = [
		'boolean' => 'bool',
		'true' => 'bool',
		'false' => 'bool',

		'double' => 'float',

		'positive-int' => 'int',
		'negative-int' => 'int',
		'non-positive-int' => 'int',
		'non-negative-int' => 'int',
		'integer' => 'int',
		'int-mask' => 'int',

		'non-empty-list' => 'array',
		'list' => 'array',
		'non-empty-array' => 'array',
		'iterable' => 'array',

		'pure-callable' => 'callable',
		'callable-string' => 'callable',

		'closed-resource' => 'resource',
		'open-resource' => 'resource',

		'never-return' => 'never',
		'never-returns' => 'never',
		'no-return' => 'never',

		'self' => 'object',
		'parent' => 'object',
		'static' => 'object',
		'$this' => 'object',

		'class-string' => 'string',
		'numeric-string' => 'string',
		'non-empty-string' => 'string',
		'non-falsy-string' => 'string',
		'truthy-string' => 'string',
		'literal-string' => 'string',
		'lowercase-string' => 'string',
		'uppercase-string' => 'string',

		'array-key' => ['int', 'string'],
		'scalar' => ['int', 'float', 'string', 'bool'],
	];

	private const array NativeKeywords = [
		'array' => true,
		'bool' => true,
		'callable' => true,
		'false' => true,
		'float' => true,
		'int' => true,
		'iterable' => true,
		'mixed' => true,
		'never' => true,
		'null' => true,
		'object' => true,
		'parent' => true,
		'self' => true,
		'static' => true,
		'string' => true,
		'true' => true,
		'void' => true,
	];

	private const array Keywords = self::NativeKeywords + [
		'boolean' => true,
		'double' => true,
		'empty' => true,
		'integer' => true,
		'list' => true,
		'max' => true,
		'min' => true,
		'number' => true,
		'numeric' => true,
		'resource' => true,
		'scalar' => true,
	];

	/** @var array<string, GenericTypeDefinition> */
	private static array $genericTypeDefinitions = [];

	public static function isKeyword(IdentifierTypeNode $type): bool
	{
		return isset(self::Keywords[$type->name])
			   || isset(self::NativeKeywords[strtolower($type->name)])
			   || str_contains($type->name, '-');
	}

	public static function isMixed(TypeNode $type): bool
	{
		return $type instanceof IdentifierTypeNode && strtolower($type->name) === 'mixed';
	}

	public static function isNull(TypeNode $type): bool
	{
		return $type instanceof IdentifierTypeNode && strtolower($type->name) === 'null';
	}

	public static function fromReflection(
		ReflectionParameter|ReflectionProperty|ReflectionFunctionAbstract $reflection,
	): ?TypeNode
	{
		if ($reflection instanceof ReflectionFunctionAbstract) {
			$type = $reflection->getReturnType() ?? $reflection->getTentativeReturnType();
		} else {
			$type = $reflection->getType();
		}

		if ($type === null) {
			return null;
		}

		return self::fromReflectionType($type);
	}

	public static function fromReflectionType(ReflectionType $reflectionType): TypeNode
	{
		if ($reflectionType instanceof ReflectionNamedType) {
			$type = new IdentifierTypeNode($reflectionType->getName());
			$type->setAttribute('reflection', true);
			return $reflectionType->allowsNull() && strtolower($type->name) !== 'null' ? new NullableTypeNode($type) : $type;
		}

		if ($reflectionType instanceof ReflectionUnionType) {
			return new UnionTypeNode(array_map(self::fromReflectionType(...), $reflectionType->getTypes()));
		}

		if ($reflectionType instanceof ReflectionIntersectionType) {
			return new IntersectionTypeNode(array_map(self::fromReflectionType(...), $reflectionType->getTypes()));
		}

		return new IdentifierTypeNode('mixed');
	}

	public static function isNullable(TypeNode $type): bool
	{
		if ($type instanceof IdentifierTypeNode && ($type->name === 'null' || $type->name === 'mixed')) {
			return true;
		}

		if ($type instanceof NullableTypeNode) {
			return true;
		}

		if ($type instanceof UnionTypeNode) {
			return self::arrayAny($type->types, self::isNullable(...));
		}

		return false;
	}

	public static function removeNullFromUnion(UnionTypeNode $node): ?TypeNode
	{
		$types = $node->types;
		$nullable = false;
		foreach ($types as $i => $type) {
			if ($type instanceof IdentifierTypeNode && $type->name === 'null') {
				$nullable = true;
				unset($types[$i]);
				break;
			}
		}

		if (!$nullable) {
			return null;
		}

		$types = array_values($types);
		if (count($types) === 1) {
			return $types[0];
		}

		return new UnionTypeNode($types);
	}

	public static function removeNull(TypeNode $type): ?TypeNode
	{
		if ($type instanceof IdentifierTypeNode && ($type->name === 'null' || $type->name === 'mixed')) {
			return null;
		}

		if ($type instanceof NullableTypeNode) {
			return $type->type;
		}

		if ($type instanceof UnionTypeNode) {
			return self::removeNullFromUnion($type);
		}

		return null;
	}

	public static function addNull(TypeNode $type): TypeNode
	{
		if (self::isNullable($type)) {
			return $type;
		}

		if ($type instanceof UnionTypeNode) {
			return new UnionTypeNode([...$type->types, new IdentifierTypeNode('null')]);
		}

		return new NullableTypeNode($type);
	}

	public static function fromValue(mixed $value): TypeNode
	{
		if (is_scalar($value) || $value === null) {
			return new IdentifierTypeNode(get_debug_type($value));
		}

		if (is_array($value)) {
			$items = [];
			$isList = array_is_list($value);

			foreach ($value as $k => $v) {
				$keyName = match (true) {
					$isList => null,
					is_int($k) => new ConstExprIntegerNode((string) $k),
					is_string($k) => new IdentifierTypeNode($k),
				};

				$items[] = new ArrayShapeItemNode(
					keyName: $keyName,
					optional: false,
					valueType: self::fromValue($v),
				);
			}

			return ArrayShapeNode::createSealed($items);
		}

		if (is_object($value)) {
			return new IdentifierTypeNode($value::class);
		}

		if (is_resource($value)) {
			return new IdentifierTypeNode('resource');
		}

		throw new LogicException('Unsupported value type');
	}

	/**
	 * @param ReflectionClass<object> $context
	 * @param list<string> $genericParameterNames
	 */
	public static function resolveClassKeywords(
		mixed $type,
		ReflectionClass $context,
		array $genericParameterNames = [],
	): void
	{
		if (is_array($type)) {
			foreach ($type as $item) {
				self::resolveClassKeywords($item, $context, $genericParameterNames);
			}
		} elseif ($type instanceof IdentifierTypeNode) {
			if ($type->hasAttribute('reflection')) {
				return;
			}

			if (!self::isKeyword($type) || $type->name === 'self' || $type->name === 'static' || $type->name === 'parent') {
				if (!in_array($type->name, $genericParameterNames, true)) {
					$type->name = ClassNameResolver::resolve($type->name, $context);
				}
			}
		} elseif ($type instanceof ArrayShapeItemNode) {
			if ($type->hasAttribute('reflection')) {
				return;
			}

			self::resolveClassKeywords($type->valueType, $context, $genericParameterNames); // intentionally not resolving key type

		} elseif (is_object($type)) {
			foreach (get_object_vars($type) as $item) {
				self::resolveClassKeywords($item, $context, $genericParameterNames);
			}
		}
	}

	public static function union(TypeNode ...$types): TypeNode
	{
		for ($i = 0; $i < count($types); $i++) {
			for ($j = $i + 1; $j < count($types); $j++) {
				if (self::isSubTypeOf($types[$i], $types[$j])) {
					array_splice($types, $i--, 1);
					continue 2;
				}

				if (self::isSubTypeOf($types[$j], $types[$i])) {
					array_splice($types, $j--, 1);
					continue 2;
				}
			}
		}

		return match (count($types)) {
			0 => new IdentifierTypeNode('never'),
			1 => $types[0],
			default => new UnionTypeNode($types),
		};
	}

	public static function intersect(TypeNode ...$types): TypeNode
	{
		for ($i = 0; $i < count($types); $i++) {
			for ($j = 0; $j < count($types); $j++) {
				if ($i === $j) {
					continue;
				}

				$a = $types[$i];
				$b = $types[$j];

				if (self::isSubTypeOf($b, $a)) {
					array_splice($types, $i--, 1);
					continue 2;
				}

				if ($b instanceof IdentifierTypeNode) {
					$b = new GenericTypeNode($b, []);
				}

				if (
					$a instanceof GenericTypeNode
					&& $b instanceof GenericTypeNode
					&& self::isSubTypeOf(self::getGenericTypeIdentifier($b), self::getGenericTypeIdentifier($a))
				) {
					$typeDef = self::getGenericTypeDefinition(self::getGenericTypeIdentifier($b));
					$downCastedType = self::downCast($a, self::getGenericTypeName($b));

					$intersectedParameters = [];
					$intersectedParameterMapping = [];
					$intersectedParameterCount = max(count($b->genericTypes), count($downCastedType->genericTypes));

					foreach ($typeDef->parameters as $parameterIndex => $parameterDef) {
						if (!isset($typeDef->parameterOffsetMapping[$intersectedParameterCount])) {
							$intersectedParameterMapping[$parameterIndex] = $parameterIndex;

						} elseif (isset($typeDef->parameterOffsetMapping[$intersectedParameterCount][$parameterIndex])) {
							$intersectedParameterIndex = $typeDef->parameterOffsetMapping[$intersectedParameterCount][$parameterIndex];
							$intersectedParameterMapping[$intersectedParameterIndex] = $parameterIndex;
						}
					}

					for ($k = 0; $k < $intersectedParameterCount; $k++) {
						if (!isset($intersectedParameterMapping[$k])) {
							throw new LogicException('Invalid generic type definition');
						}

						$intersectedParameters[$k] = self::intersect(
							self::getGenericTypeParameter($downCastedType, $intersectedParameterMapping[$k]),
							self::getGenericTypeParameter($b, $intersectedParameterMapping[$k]),
						);
					}

					$types[$j] = new GenericTypeNode($b->type, $intersectedParameters);
					array_splice($types, $i--, 1);
					continue 2;
				}
			}
		}

		return match (count($types)) {
			0 => new IdentifierTypeNode('mixed'),
			1 => $types[0],
			default => new IntersectionTypeNode($types),
		};
	}

	/**
	 * Returns true if $a is subtype of $b.
	 */
	public static function isSubTypeOf(
		TypeNode $a,
		TypeNode $b,
	): bool
	{
		// normalize types
		$a = self::normalizeType($a);
		$b = self::normalizeType($b);

		// universal subtype
		if ($a instanceof IdentifierTypeNode && $a->name === 'never') {
			return true;
		}

		// expand complex types
		if ($a instanceof UnionTypeNode) {
			return self::arrayAll($a->types, static fn (TypeNode $inner) => self::isSubTypeOf($inner, $b));
		}

		if ($b instanceof UnionTypeNode) {
			return self::arrayAny($b->types, static fn (TypeNode $inner) => self::isSubTypeOf($a, $inner));
		}

		if ($a instanceof IntersectionTypeNode) {
			return self::arrayAll($a->types, static fn (TypeNode $inner) => self::isSubTypeOf($inner, $b));
		}

		if ($b instanceof IntersectionTypeNode) {
			return self::arrayAny($b->types, static fn (TypeNode $inner) => self::isSubTypeOf($a, $inner));
		}

		if ($b instanceof IdentifierTypeNode) {
			if (!self::isKeyword($b)) {
				return match (true) {
					$a instanceof IdentifierTypeNode => $a->name === $b->name || is_a($a->name, $b->name, true),
					$a instanceof GenericTypeNode => is_a(self::getGenericTypeName($a), $b->name, true),
					default => false,
				};
			}

			return match ($b->name) {
				'array' => match (true) {
					$a instanceof ArrayTypeNode => true,
					$a instanceof ArrayShapeNode => true,
					$a instanceof IdentifierTypeNode => in_array($a->name, ['array', 'list', 'non-empty-list'], true),
					$a instanceof GenericTypeNode => in_array(self::getGenericTypeName($a), ['array', 'list', 'non-empty-list'], true),
					default => false,
				},

				'callable' => match (true) {
					$a instanceof CallableTypeNode => true,
					$a instanceof IdentifierTypeNode => self::isKeyword($a) ? $a->name === 'callable' : method_exists($a->name, '__invoke'),
					$a instanceof ConstTypeNode => match (true) {
						$a->constExpr instanceof ConstExprStringNode => is_callable($a->constExpr->value),
						$a->constExpr instanceof ConstFetchNode => is_callable(constant((string) $a->constExpr)),
						default => false,
					},
					default => false,
				},

				'false' => match (true) {
					$a instanceof IdentifierTypeNode => $a->name === 'false',
					$a instanceof ConstTypeNode => match (true) {
						$a->constExpr instanceof ConstExprFalseNode => true,
						$a->constExpr instanceof ConstFetchNode => constant((string) $a->constExpr) === false,
						default => false,
					},
					default => false,
				},

				'float' => match (true) {
					$a instanceof IdentifierTypeNode => $a->name === 'float',
					$a instanceof ConstTypeNode => match (true) {
						$a->constExpr instanceof ConstExprFloatNode => true,
						$a->constExpr instanceof ConstFetchNode => is_float(constant((string) $a->constExpr)),
						default => false,
					},
					default => false,
				},

				'int' => match (true) {
					$a instanceof IdentifierTypeNode => $a->name === 'int',
					$a instanceof GenericTypeNode => self::getGenericTypeName($a) === 'int',
					$a instanceof ConstTypeNode => match (true) {
						$a->constExpr instanceof ConstExprIntegerNode => true,
						$a->constExpr instanceof ConstFetchNode => is_int(constant((string) $a->constExpr)),
						default => false,
					},
					default => false,
				},

				'list' => match (true) {
					$a instanceof ArrayShapeNode => self::arrayAll($a->items, static fn (ArrayShapeItemNode $item, int $idx) => self::getArrayShapeKey($item) === (string) $idx),
					$a instanceof IdentifierTypeNode => $a->name === 'list' || $a->name === 'non-empty-list',
					$a instanceof GenericTypeNode => self::getGenericTypeName($a) === 'list' || self::getGenericTypeName($a) === 'non-empty-list',
					default => false,
				},

				'mixed' => true,

				'never' => $a instanceof IdentifierTypeNode && $a->name === 'never',

				'non-empty-list' => match (true) {
					$a instanceof ArrayShapeNode => self::arrayAll($a->items, static fn (ArrayShapeItemNode $item, int $idx) => self::getArrayShapeKey($item) === (string) $idx)
													&& self::arrayAny($a->items, static fn (ArrayShapeItemNode $item) => !$item->optional),
					$a instanceof IdentifierTypeNode => $a->name === 'non-empty-list',
					$a instanceof GenericTypeNode => self::getGenericTypeName($a) === 'non-empty-list',
					default => false,
				},

				'null' => match (true) {
					$a instanceof IdentifierTypeNode => $a->name === 'null',
					$a instanceof ConstTypeNode => match (true) {
						$a->constExpr instanceof ConstExprNullNode => true,
						$a->constExpr instanceof ConstFetchNode => constant((string) $a->constExpr) === null,
						default => false,
					},
					default => false,
				},

				'object' => match (true) {
					$a instanceof ObjectShapeNode => true,
					$a instanceof IdentifierTypeNode => $a->name === 'object' || !self::isKeyword($a),
					$a instanceof GenericTypeNode => !self::isKeyword(self::getGenericTypeIdentifier($a)),
					default => false,
				},

				'resource' => $a instanceof IdentifierTypeNode && $a->name === 'resource',

				'string' => match (true) {
					$a instanceof IdentifierTypeNode => $a->name === 'string',
					$a instanceof ConstTypeNode => match (true) {
						$a->constExpr instanceof ConstExprStringNode => true,
						$a->constExpr instanceof ConstFetchNode => is_string(constant((string) $a->constExpr)),
						default => false,
					},
					default => false,
				},

				'true' => match (true) {
					$a instanceof IdentifierTypeNode => $a->name === 'true',
					$a instanceof ConstTypeNode => match (true) {
						$a->constExpr instanceof ConstExprTrueNode => true,
						$a->constExpr instanceof ConstFetchNode => constant((string) $a->constExpr) === true,
						default => false,
					},
					default => false,
				},

				'void' => $a instanceof IdentifierTypeNode && $a->name === 'void',

				default => false,
			};
		}

		if ($b instanceof GenericTypeNode) {
			if (self::getGenericTypeName($b) === 'int' && count($b->genericTypes) === 2) {
				$bLowerBound = self::resolveIntegerBoundary($b->genericTypes[0], 'min', PHP_INT_MIN);
				$bUpperBound = self::resolveIntegerBoundary($b->genericTypes[1], 'max', PHP_INT_MAX);

				if ($a instanceof GenericTypeNode && count($a->genericTypes) === 2) {
					$aLowerBound = self::resolveIntegerBoundary($a->genericTypes[0], 'min', PHP_INT_MIN);
					$aUpperBound = self::resolveIntegerBoundary($a->genericTypes[1], 'max', PHP_INT_MAX);

				} elseif ($a instanceof ConstTypeNode) {
					if ($a->constExpr instanceof ConstExprIntegerNode) {
						$bound = (int) $a->constExpr->value;
						$aLowerBound = $bound;
						$aUpperBound = $bound;
					} elseif ($a->constExpr instanceof ConstFetchNode) {
						$bound = constant((string) $a->constExpr);

						if (!is_int($bound)) {
							return false;
						}

						$aLowerBound = $bound;
						$aUpperBound = $bound;

					} else {
						return false;
					}
				} else {
					return false;
				}

				return $aLowerBound >= $bLowerBound && $aUpperBound <= $bUpperBound;
			}

			return match (true) {
				$a instanceof GenericTypeNode => self::isSubTypeOfGeneric($a, $b),
				$a instanceof IdentifierTypeNode => self::isSubTypeOfGeneric(new GenericTypeNode($a, []), $b),
				$a instanceof ArrayShapeNode => self::isSubTypeOfGeneric(self::convertArrayShapeToGenericType($a), $b),
				default => false,
			};
		}

		if ($b instanceof ArrayShapeNode) {
			if (!$a instanceof ArrayShapeNode) {
				return false;
			}

			$aItemsByKey = [];

			foreach ($a->items as $item) {
				$aItemsByKey[self::getArrayShapeKey($item)] = $item;
			}

			foreach ($b->items as $bItem) {
				$bKey = self::getArrayShapeKey($bItem);
				$aItem = $aItemsByKey[$bKey] ?? null;

				if ($aItem !== null) {
					unset($aItemsByKey[$bKey]);

					if (!self::isSubTypeOf($aItem->valueType, $bItem->valueType) || $aItem->optional !== $bItem->optional) {
						return false;
					}
				} elseif (!$bItem->optional) {
					return false;
				}
			}

			return !$b->sealed || ($a->sealed && count($aItemsByKey) <= 0);
		}

		return false;
	}

	public static function inferGenericParameter(
		TypeNode $type,
		string $typeName,
		int $parameter,
	): TypeNode
	{
		$type = self::normalizeType($type);

		if ($type instanceof UnionTypeNode) {
			return self::union(...array_map(
				static fn (TypeNode $type) => self::inferGenericParameter($type, $typeName, $parameter),
				$type->types,
			));
		}

		if ($type instanceof IntersectionTypeNode) {
			return self::intersect(...array_map(
				static fn (TypeNode $type) => self::inferGenericParameter($type, $typeName, $parameter),
				$type->types,
			));
		}

		if ($type instanceof GenericTypeNode) {
			if (strcasecmp(self::getGenericTypeName($type), $typeName) === 0) {
				return self::getGenericTypeParameter($type, $parameter);
			}

			$superTypes = array_values(self::getGenericTypeSuperTypes($type));

			if (count($superTypes) > 0) {
				return self::union(...array_map(
					static fn (TypeNode $superType) => self::inferGenericParameter($superType, $typeName, $parameter),
					$superTypes,
				));
			}
		}

		throw new LogicException("Unable to infer generic parameter, {$type} is not subtype of {$typeName}");
	}

	private static function downCast(
		GenericTypeNode $type,
		string $targetTypeName,
	): GenericTypeNode
	{
		$path = self::findDownCastPath(self::getGenericTypeName($type), $targetTypeName);

		if ($path === null) {
			throw new LogicException(sprintf('Unable to downcast %s to %s', self::getGenericTypeName($type), $targetTypeName));
		}

		return self::downCastOverPath($type, $path);
	}

	/**
	 * @return list<string>|null
	 */
	private static function findDownCastPath(
		string $sourceTypeName,
		string $targetTypeName,
	): ?array
	{
		if ($sourceTypeName === $targetTypeName) {
			return [];
		}

		$targetTypeDef = self::getGenericTypeDefinition(new IdentifierTypeNode($targetTypeName));

		foreach ($targetTypeDef->extends as $possibleTarget => $value) {
			$innerPath = self::findDownCastPath($sourceTypeName, $possibleTarget);

			if ($innerPath !== null) {
				return [...$innerPath, $targetTypeName];
			}
		}

		return null;
	}

	/**
	 * @param list<string> $path
	 */
	private static function downCastOverPath(
		GenericTypeNode $type,
		array $path,
	): GenericTypeNode
	{
		if (count($path) === 0) {
			return $type;
		}

		$step = array_shift($path);
		$targetTypeDef = self::getGenericTypeDefinition(new IdentifierTypeNode($step));

		if (!isset($targetTypeDef->extends[self::getGenericTypeName($type)])) {
			throw new LogicException('Invalid downcast path');
		}

		$targetTypeParameters = array_map(static function (GenericTypeParameter $parameter): TypeNode {
			return $parameter->default ?? $parameter->bound ?? new IdentifierTypeNode('mixed');
		}, $targetTypeDef->parameters);

		foreach ($targetTypeDef->extends[self::getGenericTypeName($type)] as $sourceIndex => $typeOrIndex) {
			if (is_int($typeOrIndex)) {
				$targetTypeParameters[$typeOrIndex] = self::getGenericTypeParameter($type, $sourceIndex);
			}
		}

		return self::downCastOverPath(new GenericTypeNode(new IdentifierTypeNode($step), $targetTypeParameters), $path);
	}

	private static function isSubTypeOfGeneric(
		GenericTypeNode $a,
		GenericTypeNode $b,
	): bool
	{
		if (strcasecmp(self::getGenericTypeName($a), self::getGenericTypeName($b)) === 0) {
			$typeDef = self::getGenericTypeDefinition(self::getGenericTypeIdentifier($a));
			return self::arrayAll($typeDef->parameters, static function (GenericTypeParameter $parameter, int $idx) use ($a, $b): bool {
				$genericTypeA = self::getGenericTypeParameter($a, $idx);
				$genericTypeB = self::getGenericTypeParameter($b, $idx);

				return match ($parameter->variance) {
					GenericTypeVariance::Contravariant => self::isSubTypeOf($genericTypeB, $genericTypeA),
					GenericTypeVariance::Covariant => self::isSubTypeOf($genericTypeA, $genericTypeB),
					GenericTypeVariance::Invariant => self::isSubTypeOf($genericTypeA, $genericTypeB) && self::isSubTypeOf($genericTypeB, $genericTypeA),
				};
			});
		}

		return self::arrayAny(self::getGenericTypeSuperTypes($a), static function (GenericTypeNode $superType) use ($b): bool {
			return self::isSubTypeOf($superType, $b);
		});
	}

	/**
	 * @return array<string, GenericTypeNode>
	 */
	public static function getGenericTypeSuperTypes(GenericTypeNode $type): array
	{
		$typeDef = self::getGenericTypeDefinition(self::getGenericTypeIdentifier($type));

		$superTypes = [];
		foreach ($typeDef->extends as $superTypeName => $mapping) {
			$superTypes[$superTypeName] = new GenericTypeNode(new IdentifierTypeNode($superTypeName), array_map(static function (TypeNode|int $typeOrIndex) use ($type): TypeNode {
				return $typeOrIndex instanceof TypeNode ? $typeOrIndex : self::getGenericTypeParameter($type, $typeOrIndex);
			}, $mapping));
		}

		return $superTypes;
	}

	private static function getGenericTypeParameter(
		GenericTypeNode $type,
		int $index,
	): TypeNode
	{
		$typeDef = self::getGenericTypeDefinition(self::getGenericTypeIdentifier($type));

		if (!isset($typeDef->parameters[$index])) {
			throw new LogicException("Generic type {$type->type} has no parameter at index {$index}");
		}

		$parameterDef = $typeDef->parameters[$index];
		$count = count($type->genericTypes);

		if (isset($typeDef->parameterOffsetMapping[$count])) {
			$index = $typeDef->parameterOffsetMapping[$count][$index] ?? -1;
		}

		return $type->genericTypes[$index] ?? $parameterDef->default ?? $parameterDef->bound ?? new IdentifierTypeNode('mixed');
	}

	public static function getGenericTypeDefinition(IdentifierTypeNode $type): GenericTypeDefinition
	{
		return self::$genericTypeDefinitions[$type->name] ??= match ($type->name) {
			'array' => new GenericTypeDefinition(
				extends: [
					'iterable' => [0, 1],
				],
				parameters: [
					new GenericTypeParameter(
						name: 'K',
						variance: GenericTypeVariance::Covariant,
						bound: new UnionTypeNode([new IdentifierTypeNode('int'), new IdentifierTypeNode('string')]),
					),
					new GenericTypeParameter(
						name: 'V',
						variance: GenericTypeVariance::Covariant,
					),
				],
				parameterOffsetMapping: [
					1 => [null, 0],
				],
			),

			'list' => new GenericTypeDefinition(
				extends: [
					'array' => [new IdentifierTypeNode('int'), 0],
				],
				parameters: [
					new GenericTypeParameter(
						name: 'T',
						variance: GenericTypeVariance::Covariant,
					),
				],
			),

			'iterable' => new GenericTypeDefinition(
				parameters: [
					new GenericTypeParameter(
						name: 'K',
						variance: GenericTypeVariance::Covariant,
					),
					new GenericTypeParameter(
						name: 'V',
						variance: GenericTypeVariance::Covariant,
					),
				],
				parameterOffsetMapping: [
					1 => [null, 0],
				],
			),

			'non-empty-list' => new GenericTypeDefinition(
				extends: [
					'list' => [0],
				],
				parameters: [
					new GenericTypeParameter(
						name: 'T',
						variance: GenericTypeVariance::Covariant,
					),
				],
			),

			BackedEnum::class => new GenericTypeDefinition(
				parameters: [
					new GenericTypeParameter(
						name: 'T',
						variance: GenericTypeVariance::Covariant,
						bound: new UnionTypeNode([new IdentifierTypeNode('int'), new IdentifierTypeNode('string')]),
					),
				],
			),

			default => self::isKeyword($type) ? new GenericTypeDefinition() : self::getGenericTypeDefinitionFromPhpDoc($type->name),
		};
	}

	/**
	 * The parser writes the name of a generic type as an identifier, a name node comes only from tools that turn
	 * a resolved type back into a PHPDoc node.
	 */
	private static function getGenericTypeIdentifier(GenericTypeNode $type): IdentifierTypeNode
	{
		$name = $type->type;

		return $name instanceof IdentifierTypeNode ? $name : new IdentifierTypeNode($name->toString());
	}

	private static function getGenericTypeName(GenericTypeNode $type): string
	{
		return self::getGenericTypeIdentifier($type)->name;
	}

	private static function getGenericTypeDefinitionFromPhpDoc(string $className): GenericTypeDefinition
	{
		if (!class_exists($className) && !interface_exists($className)) {
			return new GenericTypeDefinition();
		}

		$classReflection = new ReflectionClass($className);
		$classPhpDoc = $classReflection->getDocComment();

		if ($classPhpDoc === false) {
			return new GenericTypeDefinition();
		}

		$phpDocNode = self::parsePhpDoc($classPhpDoc);
		$extends = [];
		$genericParameters = [];

		foreach ($phpDocNode->children as $node) {
			if ($node instanceof PhpDocTagNode && $node->value instanceof TemplateTagValueNode) {
				$variance = match (true) {
					str_ends_with($node->name, '-covariant') => GenericTypeVariance::Covariant,
					str_ends_with($node->name, '-contravariant') => GenericTypeVariance::Contravariant,
					default => GenericTypeVariance::Invariant,
				};

				$genericParameters[$node->value->name] = new GenericTypeParameter(
					name: $node->value->name,
					variance: $variance,
					bound: $node->value->bound,
					default: $node->value->default,
				);
			}
		}

		foreach ($genericParameters as $genericParameter) {
			self::resolveClassKeywords($genericParameter->bound, $classReflection, array_keys($genericParameters));
			self::resolveClassKeywords($genericParameter->default, $classReflection, array_keys($genericParameters));
		}

		$genericParameterOffsets = array_flip(array_keys($genericParameters));

		foreach ($phpDocNode->children as $node) {
			if ($node instanceof PhpDocTagNode && ($node->value instanceof ImplementsTagValueNode || $node->value instanceof ExtendsTagValueNode)) {
				self::resolveClassKeywords($node->value->type, $classReflection, array_keys($genericParameters));
				$extends[self::getGenericTypeName($node->value->type)] = array_values(
					array_map(static function (TypeNode $type) use ($genericParameterOffsets): TypeNode|int {
						return $type instanceof IdentifierTypeNode && isset($genericParameterOffsets[$type->name])
							? $genericParameterOffsets[$type->name]
							: $type;
					}, $node->value->type->genericTypes),
				);
			}
		}

		return new GenericTypeDefinition(
			extends: $extends,
			parameters: array_values($genericParameters),
		);
	}

	private static function parsePhpDoc(string $phpDoc): PhpDocNode
	{
		$config = new ParserConfig([]);
		$phpDocLexer = new Lexer($config);
		$phpDocConstExprParser = new ConstExprParser($config);
		$phpDocTypeParser = new TypeParser($config, $phpDocConstExprParser);
		$phpDocParser = new PhpDocParser($config, $phpDocTypeParser, $phpDocConstExprParser);
		$phpDocTokens = $phpDocLexer->tokenize($phpDoc);

		return $phpDocParser->parse(new TokenIterator($phpDocTokens));
	}

	private static function convertArrayShapeToGenericType(ArrayShapeNode $type): GenericTypeNode
	{
		$valueType = new UnionTypeNode(array_map(static fn (ArrayShapeItemNode $item) => $item->valueType, $type->items));

		if (self::arrayAll($type->items, static fn (ArrayShapeItemNode $item, int $idx) => self::getArrayShapeKey($item) === (string) $idx)) {
			return new GenericTypeNode(new IdentifierTypeNode('list'), [$valueType]);
		}

		$keyType = new UnionTypeNode(array_map(self::getArrayShapeKeyType(...), $type->items));
		return new GenericTypeNode(new IdentifierTypeNode('array'), [$keyType, $valueType]);
	}

	private static function getArrayShapeKey(ArrayShapeItemNode $item): string
	{
		if ($item->keyName instanceof ConstExprStringNode || $item->keyName instanceof ConstExprIntegerNode) {
			return $item->keyName->value;
		}
//		if ($item->keyName instanceof IdentifierTypeNode) {
//			return $item->keyName->name;
//		}

		throw new LogicException('Invalid array shape key');
	}

	private static function getArrayShapeKeyType(ArrayShapeItemNode $item): TypeNode
	{
		if ($item->keyName instanceof ConstExprStringNode || $item->keyName instanceof ConstExprIntegerNode) {
			return new ConstTypeNode($item->keyName);
		}
//		if ($item->keyName instanceof IdentifierTypeNode) {
//			return new ConstTypeNode(new ConstExprStringNode($item->keyName->name, ConstExprStringNode::SINGLE_QUOTED));
//		}

		throw new LogicException('Invalid array shape key');
	}

	public static function normalize(TypeNode $type): TypeNode
	{
		if ($type instanceof IdentifierTypeNode) {
			return match (strtolower($type->name)) {
				'double' => new IdentifierTypeNode('float'),
				'integer' => new IdentifierTypeNode('int'),
				'negative-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new IdentifierTypeNode('min'),
					new ConstTypeNode(new ConstExprIntegerNode('-1')),
				]),
				'non-negative-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new ConstTypeNode(new ConstExprIntegerNode('0')),
					new IdentifierTypeNode('max'),
				]),
				'non-positive-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new IdentifierTypeNode('min'),
					new ConstTypeNode(new ConstExprIntegerNode('0')),
				]),
				'noreturn' => new IdentifierTypeNode('never'),
				'number' => new UnionTypeNode([new IdentifierTypeNode('int'), new IdentifierTypeNode('float')]),
				'positive-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new ConstTypeNode(new ConstExprIntegerNode('1')),
					new IdentifierTypeNode('max'),
				]),
				'scalar' => new UnionTypeNode([
					new IdentifierTypeNode('int'),
					new IdentifierTypeNode('float'),
					new IdentifierTypeNode('string'),
					new IdentifierTypeNode('bool'),
				]),
				default => self::isKeyword($type) ? new IdentifierTypeNode(strtolower($type->name)) : $type,
			};
		}

		if ($type instanceof UnionTypeNode) {
			$nullable = false;
			$types = $type->types;
			foreach ($types as $i => $subType) {
				if ($subType instanceof IdentifierTypeNode && strtolower($subType->name) === 'null') {
					$nullable = true;
					unset($types[$i]);
					break;
				}
			}

			if ($nullable) {
				$list = array_values($types);

				if (count($list) > 1) {
					return new NullableTypeNode(new UnionTypeNode(array_values($types)));
				}

				return new NullableTypeNode($list[0] ?? new IdentifierTypeNode('mixed'));
			}

			return $type;
		}

		if ($type instanceof ArrayTypeNode) {
			return new GenericTypeNode(new IdentifierTypeNode('array'), [
				new UnionTypeNode([new IdentifierTypeNode('int'), new IdentifierTypeNode('string')]),
				self::normalizeType($type->type),
			]);
		}

		if ($type instanceof ArrayShapeNode) {
			$newItems = [];
			$newAutoIndex = 0;

			foreach ($type->items as $item) {
				if ($item->keyName === null) {
					$newItems[] = new ArrayShapeItemNode(
						keyName: new ConstExprIntegerNode((string) ($newAutoIndex++)),
						optional: $item->optional,
						valueType: $item->valueType,
					);

				} elseif ($item->keyName instanceof ConstExprIntegerNode) {
					$newAutoIndex = max($newAutoIndex, ((int) ($item->keyName->value)) + 1);
					$newItems[] = $item;

				} elseif ($item->keyName instanceof ConstExprStringNode && self::isNumericInt($item->keyName->value)) {
					$newAutoIndex = max($newAutoIndex, ((int) ($item->keyName->value)) + 1);
					$newItems[] = new ArrayShapeItemNode(
						keyName: new ConstExprIntegerNode($item->keyName->value),
						optional: $item->optional,
						valueType: $item->valueType,
					);

				} elseif ($item->keyName instanceof IdentifierTypeNode) {
					$newItems[] = new ArrayShapeItemNode(
						keyName: new ConstExprStringNode($item->keyName->name, ConstExprStringNode::SINGLE_QUOTED),
						optional: $item->optional,
						valueType: $item->valueType,
					);

				} else {
					$newItems[] = $item;
				}
			}

			return $type->sealed
				? ArrayShapeNode::createSealed($newItems, $type->kind)
				: ArrayShapeNode::createUnsealed($newItems, null, $type->kind);
		}

		return $type;
	}

	/**
	 * @return non-empty-list<'int'|'string'|'float'|'bool'|'array'|'null'>|null
	 */
	public static function getUserSafeTypes(TypeNode $type): ?array
	{
		$type = self::simplifyType($type);

		if ($type instanceof IdentifierTypeNode) {
			if (!isset(self::UserSafeTypes[$type->name])) {
				return null;
			}

			return [$type->name];
		}

		if ($type instanceof UnionTypeNode) {
			$types = [];
			foreach ($type->types as $subType) {
				$ret = self::getUserSafeTypes($subType);
				if ($ret === null) {
					return null;
				}

				$types[] = $ret;
			}

			if ($types === []) {
				return null;
			}

			return array_merge(...$types);
		}

		return null;
 	}

	public static function simplifyType(TypeNode $type): TypeNode
	{
		if ($type instanceof IdentifierTypeNode) {
			if (self::isKeyword($type)) {
				$name = strtolower($type->name);
				if (isset(self::SimplifiedTypes[$name])) {
					$types = self::SimplifiedTypes[$name];
					if (is_array($types)) {
						return new UnionTypeNode(array_map(fn (string $type): IdentifierTypeNode => new IdentifierTypeNode($type), $types));
					}

					return new IdentifierTypeNode($types);
				}

				return new IdentifierTypeNode($name);
			}
			if ($type->name === Generator::class) {
				return new IdentifierTypeNode('array');
			}

			return $type;
		}

		if ($type instanceof NullableTypeNode) {
			return new UnionTypeNode([self::simplifyType($type->type), new IdentifierTypeNode('null')]);
		}

		if ($type instanceof ArrayTypeNode || $type instanceof ArrayShapeNode) {
			return new IdentifierTypeNode('array');
		}

		if ($type instanceof ObjectShapeNode) {
			return new IdentifierTypeNode('object');
		}

		if ($type instanceof GenericTypeNode) {
			return self::simplifyType($type->type);
		}

		return $type;
	}

	private static function normalizeType(TypeNode $type): TypeNode
	{
		if ($type instanceof IdentifierTypeNode) {
			return match (strtolower($type->name)) {
				'bool', 'boolean' => new UnionTypeNode([
					new IdentifierTypeNode('true'),
					new IdentifierTypeNode('false'),
				]),
				'double' => new IdentifierTypeNode('float'),
				'integer' => new IdentifierTypeNode('int'),
				'iterable' => new UnionTypeNode([
					new IdentifierTypeNode('array'),
					new IdentifierTypeNode(Traversable::class),
				]),
				'negative-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new IdentifierTypeNode('min'),
					new ConstTypeNode(new ConstExprIntegerNode('-1')),
				]),
				'non-negative-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new ConstTypeNode(new ConstExprIntegerNode('0')),
					new IdentifierTypeNode('max'),
				]),
				'non-positive-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new IdentifierTypeNode('min'),
					new ConstTypeNode(new ConstExprIntegerNode('0')),
				]),
				'noreturn' => new IdentifierTypeNode('never'),
				'number' => new UnionTypeNode([new IdentifierTypeNode('int'), new IdentifierTypeNode('float')]),
				'positive-int' => new GenericTypeNode(new IdentifierTypeNode('int'), [
					new ConstTypeNode(new ConstExprIntegerNode('1')),
					new IdentifierTypeNode('max'),
				]),
				'scalar' => new UnionTypeNode([
					new IdentifierTypeNode('int'),
					new IdentifierTypeNode('float'),
					new IdentifierTypeNode('string'),
					new IdentifierTypeNode('bool'),
				]),
				default => self::isKeyword($type) ? new IdentifierTypeNode(strtolower($type->name)) : $type,
			};
		}

		if ($type instanceof NullableTypeNode) {
			return new UnionTypeNode([new IdentifierTypeNode('null'), self::normalizeType($type->type)]);
		}

		if ($type instanceof ArrayTypeNode) {
			return new GenericTypeNode(new IdentifierTypeNode('array'), [
				new UnionTypeNode([new IdentifierTypeNode('int'), new IdentifierTypeNode('string')]),
				self::normalizeType($type->type),
			]);
		}

		if ($type instanceof ArrayShapeNode) {
			$newItems = [];
			$newAutoIndex = 0;

			foreach ($type->items as $item) {
				if ($item->keyName === null) {
					$newItems[] = new ArrayShapeItemNode(
						keyName: new ConstExprIntegerNode((string) ($newAutoIndex++)),
						optional: $item->optional,
						valueType: $item->valueType,
					);

				} elseif ($item->keyName instanceof ConstExprIntegerNode) {
					$newAutoIndex = max($newAutoIndex, ((int) ($item->keyName->value)) + 1);
					$newItems[] = $item;

				} elseif ($item->keyName instanceof ConstExprStringNode && self::isNumericInt($item->keyName->value)) {
					$newAutoIndex = max($newAutoIndex, ((int) ($item->keyName->value)) + 1);
					$newItems[] = new ArrayShapeItemNode(
						keyName: new ConstExprIntegerNode($item->keyName->value),
						optional: $item->optional,
						valueType: $item->valueType,
					);

				} elseif ($item->keyName instanceof IdentifierTypeNode) {
					$newItems[] = new ArrayShapeItemNode(
						keyName: new ConstExprStringNode($item->keyName->name, ConstExprStringNode::SINGLE_QUOTED),
						optional: $item->optional,
						valueType: $item->valueType,
					);

				} else {
					$newItems[] = $item;
				}
			}

			return $type->sealed
				? ArrayShapeNode::createSealed($newItems, $type->kind)
				: ArrayShapeNode::createUnsealed($newItems, null, $type->kind);
		}

		if ($type instanceof GenericTypeNode) {
			if (
				strtolower(self::getGenericTypeName($type)) === 'int'
				&& count($type->genericTypes) === 2
				&& $type->genericTypes[0] instanceof IdentifierTypeNode
				&& $type->genericTypes[1] instanceof IdentifierTypeNode
				&& strtolower($type->genericTypes[0]->name) === 'min'
				&& strtolower($type->genericTypes[1]->name) === 'max'
			) {
				return new IdentifierTypeNode('int');
			}

			if (self::isKeyword(self::getGenericTypeIdentifier($type))) {
				return new GenericTypeNode(new IdentifierTypeNode(strtolower(self::getGenericTypeName($type))), $type->genericTypes);
			}
		}

		return $type;
	}

	private static function resolveIntegerBoundary(
		TypeNode $boundaryType,
		string $extremeName,
		int $extremeValue,
	): int
	{
		if ($boundaryType instanceof ConstTypeNode && $boundaryType->constExpr instanceof ConstExprIntegerNode) {
			return (int) $boundaryType->constExpr->value;
		}

		if ($boundaryType instanceof IdentifierTypeNode && $boundaryType->name === $extremeName) {
			return $extremeValue;
		}

		throw new LogicException('Invalid integer boundary type');
	}

	/**
	 * Native equivalent of array_any() from PHP 8.4.
	 *
	 * @template TKey of array-key
	 * @template TValue
	 * @param array<TKey, TValue> $items
	 * @param callable(TValue, TKey): bool $predicate
	 */
	private static function arrayAny(array $items, callable $predicate): bool
	{
		foreach ($items as $key => $item) {
			if ($predicate($item, $key)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Native equivalent of array_all() from PHP 8.4.
	 *
	 * @template TKey of array-key
	 * @template TValue
	 * @param array<TKey, TValue> $items
	 * @param callable(TValue, TKey): bool $predicate
	 */
	private static function arrayAll(array $items, callable $predicate): bool
	{
		foreach ($items as $key => $item) {
			if (!$predicate($item, $key)) {
				return false;
			}
		}

		return true;
	}

	private static function isNumericInt(string $value): bool
	{
		return preg_match('#^[+-]?[0-9]+$#D', $value) === 1;
	}

}
