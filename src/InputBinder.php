<?php

declare(strict_types=1);

namespace Switon\Binding;

use ReflectionClass;
use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use Switon\Binding\Exception\InputBindingNestingDepthExceededException;
use Switon\Binding\Exception\UnsupportedParameterTypeException;
use Switon\Core\Attribute\Autowired;
use Switon\Core\Attributes;
use Switon\Core\MakerInterface;
use Switon\Validating\Attribute\ArrayOf;
use Switon\Validating\Attribute\Date;
use Switon\Validating\Attribute\Required;
use Switon\Validating\Attribute\Type;
use Switon\Validating\ConstraintInterface;
use Switon\Validating\Exception\ValidateFailedException;
use Switon\Validating\Validation;
use Switon\Validating\ValidatorInterface;

/**
 * Shared typed-input binding engine for array-backed input sources.
 *
 * Guidance: Keep source selection in resolvers; this binder only handles type mapping and validation.
 *
 * @see \Switon\Binding\InputBinderInterface
 * @see \Switon\Validating\ValidatorInterface
 */
class InputBinder implements InputBinderInterface
{
    #[Autowired] protected ValidatorInterface $validator;
    #[Autowired] protected MakerInterface $maker;

    /** Maximum nesting depth to prevent infinite recursion */
    protected const int MAX_NESTING_DEPTH = 10;

    /**
     * @param class-string $type
     * @param array<string, mixed> $source
     */
    public function bind(string $type, array $source): object
    {
        $validation = $this->validator->beginValidate($source);

        $input = $this->populate($type, $source, $validation, '', 0);

        $this->validator->endValidate($validation);

        return $input;
    }

    /**
     * Validates required state for one typed-input property.
     */
    protected function validateRequired(Validation $validation, ReflectionProperty $rProperty): void
    {
        $required = Attributes::first($rProperty, Required::class);

        if ($required !== null) {
            $validation->validate($required);
            return;
        }

        $validation->validate(new Required());
    }

    /**
     * {@inheritDoc}
     */
    public function normalizePropertyInput(ReflectionProperty $property, mixed $value): mixed
    {
        foreach ($property->getAttributes() as $attribute) {
            $attributeClass = $attribute->getName();
            if (!method_exists($attributeClass, 'normalizeInput')) {
                continue;
            }

            $normalizer = $this->maker->make($attributeClass, $attribute->getArguments());
            if (!method_exists($normalizer, 'normalizeInput')) {
                continue;
            }

            $value = $normalizer->normalizeInput($property, $value);
        }

        return $value;
    }

    /**
     * Populates one typed input object and validates fields at the current level.
     *
     * @param class-string $type Input class name
     * @param array<string, mixed> $data Source data for current object
     * @param Validation $validation Shared validation context
     * @param string $path Current field path
     * @param int $depth Current nesting depth
     *
     * @return object Populated input object
     *
     * @throws \Switon\Binding\Exception\InputBindingNestingDepthExceededException
     */
    protected function populate(string $type, array $data, Validation $validation, string $path, int $depth): object
    {
        if ($depth >= self::MAX_NESTING_DEPTH) {
            InputBindingNestingDepthExceededException::raise(
                'Input nesting depth exceeds maximum ({depth} levels)',
                ['depth' => $depth]
            );
        }

        if ($this->acceptsArrayConstructor($type)) {
            return new $type($data);
        }

        $rClass = new ReflectionClass($type);
        $input = $this->maker->make($type);

        foreach ($rClass->getProperties(ReflectionProperty::IS_PUBLIC) as $rProperty) {
            $field = $rProperty->getName();
            $fullPath = $path ? "$path.$field" : $field;

            if (Attributes::has($rProperty, Autowired::class)) {
                continue;
            }

            // Nested objects share the error map. Each rule sees the raw siblings at its own level.
            $validation->source = $data;
            $validation->sourceClass = $type;
            $validation->field = $fullPath;
            $validation->value = $data[$field] ?? null;

            $rType = $rProperty->getType();
            if ($rType !== null && !$rType instanceof ReflectionNamedType) {
                UnsupportedParameterTypeException::raise(
                    'Unsupported property type for "{class}::${field}": only named types are supported.',
                    ['class' => $type, 'field' => $field]
                );
            }
            $validation->targetType = $rType?->getName();
            $hasDefaultValue = $rProperty->hasDefaultValue();
            $isNullable = $rType === null || $rType->allowsNull();
            $hasExplicitRequired = Attributes::has($rProperty, Required::class);

            $fieldExists = array_key_exists($field, $data);
            // Test raw input before normalization. A trusted default may lie outside the input range.
            $shouldUseDefault = $fieldExists && $hasDefaultValue && ($validation->value === null || $validation->value === '');

            if (Attributes::has($rProperty, ArrayOf::class)) {
                $arrayData = $data[$field] ?? null;

                if ($fieldExists) {
                    if (is_array($arrayData)) {
                        if ($hasDefaultValue && $arrayData === []) {
                            $defaultValue = $rProperty->getDefaultValue();
                            if ($defaultValue === []) {
                                $input->$field = $defaultValue;
                                continue;
                            }
                        }

                        $this->validateArrayCount($rProperty, $arrayData, $validation, $fullPath);
                        $input->$field = $this->populateArray($rProperty, $arrayData, $validation, $fullPath, $depth);
                    } else {
                        $validation->field = $fullPath;
                        $validation->value = $arrayData;
                        $validation->validate(new Type('array'));
                    }
                } else {
                    if ($hasDefaultValue) {
                        $input->$field = $rProperty->getDefaultValue();
                    } elseif ($isNullable) {
                        $input->$field = null;
                    } else {
                        $this->validateRequired($validation, $rProperty);
                    }
                }

                continue;
            }

            if ($rType && !$rType->isBuiltin() && $this->shouldPopulateNested($nestedType = $rType->getName())) {
                $nestedData = $data[$field] ?? null;

                if ($nestedData === null && $isNullable) {
                    $input->$field = null;
                } elseif (!$fieldExists) {
                    if ($hasDefaultValue) {
                        $input->$field = $rProperty->getDefaultValue();
                    } elseif ($isNullable) {
                        $input->$field = null;
                    } else {
                        $this->validateRequired($validation, $rProperty);
                    }
                } elseif (!is_array($nestedData)) {
                    $validation->field = $fullPath;
                    $validation->value = $nestedData;
                    $validation->validate(new Type('array'));
                } elseif ($this->acceptsArrayConstructor($nestedType) || $nestedData !== []) {
                    $input->$field = $this->populate($nestedType, $nestedData, $validation, $fullPath, $depth + 1);
                } elseif ($hasDefaultValue) {
                    $input->$field = $rProperty->getDefaultValue();
                } elseif ($isNullable) {
                    $input->$field = null;
                } else {
                    $this->validateRequired($validation, $rProperty);
                }

                continue;
            }

            if ($fieldExists && !$shouldUseDefault) {
                try {
                    $validation->value = $this->normalizePropertyInput($rProperty, $validation->value);
                } catch (ValidateFailedException $e) {
                    // A property normalizer only knows the local name, not its enclosing DTO or array index.
                    $errors = $e->getErrors();
                    if ($path === '' || !isset($errors[$field]) || isset($errors[$fullPath])) {
                        throw $e;
                    }

                    $errors[$fullPath] = $errors[$field];
                    unset($errors[$field]);
                    $e::raiseForValidationFailed($errors, $e->getCode(), $e);
                }

                if ($validation->value === null) {
                    if ($isNullable) {
                        if ($hasExplicitRequired) {
                            $validation->validate(Attributes::first($rProperty, Required::class));
                        }
                        $input->$field = null;
                        continue;
                    }

                    $this->validateRequired($validation, $rProperty);
                    continue;
                }

                // Date owns conversion for date fields. Otherwise prefer the property's explicit Type.
                $conversion = $rProperty->getAttributes(Date::class, ReflectionAttribute::IS_INSTANCEOF)[0]
                    ?? $rProperty->getAttributes(Type::class, ReflectionAttribute::IS_INSTANCEOF)[0]
                    ?? null;
                if ($conversion !== null) {
                    $validation->validate($this->maker->make($conversion->getName(), $conversion->getArguments()));
                } elseif ($rType !== null) {
                    $validation->validate(new Type($rType->getName()));
                }

                foreach ($rProperty->getAttributes(ConstraintInterface::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                    if ($validation->hasError($fullPath)) {
                        break;
                    }
                    $name = $attribute->getName();
                    if (is_a($name, Required::class, true) || is_a($name, Type::class, true) || is_a($name, Date::class, true)) {
                        continue;
                    }
                    $validation->validate($this->maker->make($name, $attribute->getArguments()));
                }

                // Keep collecting field errors instead of assigning an unconverted value to a typed property.
                if (!$validation->hasError($fullPath)) {
                    $input->$field = $validation->value;
                }
                continue;
            }

            if ($hasDefaultValue) {
                $input->$field = $rProperty->getDefaultValue();
            } elseif ($isNullable) {
                $input->$field = null;
            } else {
                $this->validateRequired($validation, $rProperty);
            }
        }

        return $input;
    }

    /**
     * Whether `$type` is a value object constructable in one shot from a single array argument
     * (`new $type($data)`): its constructor's first parameter accepts an array and any further parameters
     * are optional. Such types are built directly instead of populated property-by-property.
     *
     * @param class-string $type
     */
    protected function acceptsArrayConstructor(string $type): bool
    {
        if (!class_exists($type)) {
            return false;
        }

        $constructor = (new ReflectionClass($type))->getConstructor();
        if ($constructor === null) {
            return false;
        }

        $parameters = $constructor->getParameters();
        if ($parameters === []) {
            return false;
        }

        foreach (array_slice($parameters, 1) as $parameter) {
            if (!$parameter->isOptional()) {
                return false;
            }
        }

        return $this->typeAcceptsArray($parameters[0]->getType());
    }

    /** Whether a parameter type accepts an array value (`array`/`iterable`, directly or within a union). */
    protected function typeAcceptsArray(?ReflectionType $type): bool
    {
        if ($type instanceof ReflectionNamedType) {
            return in_array($type->getName(), ['array', 'iterable'], true);
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $inner) {
                if ($inner instanceof ReflectionNamedType && in_array($inner->getName(), ['array', 'iterable'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @phpstan-assert-if-true class-string $type */
    protected function shouldPopulateNested(string $type): bool
    {
        if (!class_exists($type)) {
            return false;
        }

        return !(new ReflectionClass($type))->isInternal();
    }

    protected function getArrayOfAttribute(ReflectionProperty $property): ?ArrayOf
    {
        $attribute = $property->getAttributes(ArrayOf::class, ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
        if ($attribute === null) {
            return null;
        }

        /** @var ArrayOf $instance */
        $instance = $this->maker->make($attribute->getName(), $attribute->getArguments());
        return $instance;
    }

    /**
     * @return string|null
     */
    protected function getArrayItemType(ReflectionProperty $property): ?string
    {
        return $this->getArrayOfAttribute($property)?->type;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    protected function validateArrayCount(ReflectionProperty $property, array $data, Validation $validation, string $path): void
    {
        $attribute = $this->getArrayOfAttribute($property);
        if ($attribute === null) {
            return;
        }

        $count = count($data);
        if ($attribute->minItems !== null && $count < $attribute->minItems) {
            $validation->field = $path;
            $validation->value = $data;
            $validation->addError(
                'The {field} must contain at least {minItems} items.',
                ['minItems' => $attribute->minItems]
            );
            return;
        }

        if ($attribute->maxItems !== null && $count > $attribute->maxItems) {
            $validation->field = $path;
            $validation->value = $data;
            $validation->addError(
                'The {field} must contain at most {maxItems} items.',
                ['maxItems' => $attribute->maxItems]
            );
        }
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    protected function populateArray(ReflectionProperty $property, array $data, Validation $validation, string $path, int $depth): array
    {
        $itemType = $this->getArrayItemType($property);
        if ($itemType === null) {
            return $data;
        }

        $result = [];

        foreach ($data as $index => $value) {
            $itemPath = $path . '.' . $index;

            if ($value === null) {
                $validation->field = $itemPath;
                $validation->value = null;
                $validation->validate(new Required());
                continue;
            }

            if (class_exists($itemType)) {
                if (!is_array($value)) {
                    $validation->field = $itemPath;
                    $validation->value = $value;
                    $validation->targetType = 'array';
                    $validation->validate(new Type('array'));
                    $result[$index] = $value;
                    continue;
                }

                $result[$index] = $this->populate($itemType, $value, $validation, $itemPath, $depth + 1);
                continue;
            }

            $validation->field = $itemPath;
            $validation->value = $value;
            $validation->targetType = $itemType;
            $validation->validate(new Type($itemType));
            $result[$index] = $validation->value;
        }

        return $result;
    }
}
