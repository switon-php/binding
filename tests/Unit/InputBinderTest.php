<?php

declare(strict_types=1);

namespace Switon\Binding\Tests\Unit;

use ReflectionProperty;
use Switon\Binding\Exception\InputBindingNestingDepthExceededException;
use Switon\Binding\Exception\UnsupportedParameterTypeException;
use Switon\Binding\InputBinder;
use Switon\Binding\Tests\Unit\Fixtures\BindingConversionFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingGroupFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingUnionFixture;
use Switon\Binding\Tests\TestCase;
use Switon\Binding\Tests\Unit\Fixtures\BindingDateInputFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingDateIntInputFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingArrayConstructedBag;
use Switon\Binding\Tests\Unit\Fixtures\BindingArrayConstructedInputFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingInputFixtures;
use Switon\Binding\Tests\Unit\Fixtures\BindingNestedInput;
use Switon\Binding\Tests\Unit\Fixtures\BindingAutowiredInputFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingNotEmptyCodeFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingNullNormalizedFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingRejectingNestedFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingRequiredListFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingSlugRequiredFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingTagsInputFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingTrustedDefaultsFixture;
use Switon\Binding\Tests\Unit\Fixtures\BindingUpperTitleFixture;
use Switon\Core\MakerInterface;
use Switon\Validating\Attribute\ArrayOf;
use Switon\Validating\Exception\ValidateFailedException;
use Switon\Validating\ValidatorInterface;
use DateTime;

require_once __DIR__ . '/Fixtures/BindingInputFixtures.php';

class InputBinderTest extends TestCase
{
    protected function createBinder(ValidatorInterface $validator): InputBinder
    {
        $maker = $this->container->get(MakerInterface::class);

        return new class ($validator, $maker) extends InputBinder {
            public function __construct(
                ValidatorInterface $validator,
                MakerInterface $maker
            ) {
                $this->validator = $validator;
                $this->maker = $maker;
            }
        };
    }

    public function testExplicitTypeConvertsBeforeAssignment(): void
    {
        $binder = $this->container->make(InputBinder::class);
        $input = $binder->bind(BindingConversionFixture::class, ['age' => '18', 'enabled' => 'N', 'flag' => 'yes']);

        self::assertSame(18, $input->age);
        self::assertFalse($input->enabled);
        self::assertSame(1, $input->flag);
    }

    public function testInvalidTypedValuesProduceOneFieldErrorMap(): void
    {
        $binder = $this->container->make(InputBinder::class);
        try {
            $binder->bind(BindingConversionFixture::class, ['age' => 'bad', 'enabled' => 'yes', 'flag' => '2']);
            self::fail('Expected all three conversions to fail.');
        } catch (ValidateFailedException $e) {
            self::assertSame(['age', 'enabled', 'flag'], array_keys($e->getErrors()));
        }
    }

    public function testUnionPropertyReportsItsDeclaration(): void
    {
        $this->expectException(UnsupportedParameterTypeException::class);
        $this->expectExceptionMessage('BindingUnionFixture::$id');
        $this->container->make(InputBinder::class)->bind(BindingUnionFixture::class, ['id' => 1]);
    }

    public function testDeclaredDefaultsCanFallOutsideTheExternalInputRules(): void
    {
        $binder = $this->container->make(InputBinder::class);
        foreach ([[], ['limit' => null, 'name' => null], ['limit' => '', 'name' => '']] as $source) {
            $input = $binder->bind(BindingTrustedDefaultsFixture::class, $source);
            self::assertSame(0, $input->limit);
            self::assertSame('', $input->name);
        }

        $input = $binder->bind(BindingTrustedDefaultsFixture::class, ['limit' => '25', 'name' => ' Ada ']);
        self::assertSame(25, $input->limit);
        self::assertSame('Ada', $input->name);
    }

    public function testSubmittedZeroAndWhitespaceStillRunConstraints(): void
    {
        $binder = $this->container->make(InputBinder::class);
        foreach ([0, '0', false] as $limit) {
            try {
                $binder->bind(BindingTrustedDefaultsFixture::class, ['limit' => $limit, 'name' => '   ']);
                self::fail('Expected both submitted fields to fail validation.');
            } catch (ValidateFailedException $e) {
                self::assertSame(['limit', 'name'], array_keys($e->getErrors()));
            }
        }
    }

    public function testBindTreatsNullAsMissingAndKeepsDefaultValue(): void
    {
        $validator = $this->createMock(ValidatorInterface::class);
        $validation = new \Switon\Validating\Validation($validator, ['child' => null]);
        $validator->expects($this->once())->method('beginValidate')->willReturn($validation);
        $validator->expects($this->once())->method('endValidate');

        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingInputFixtures::class, ['child' => null]);

        self::assertSame('default-child', $input->child);
    }

    public function testBindTreatsNestedNullAsMissingAndKeepsDefaultValue(): void
    {
        $validator = $this->createMock(ValidatorInterface::class);
        $validation = new \Switon\Validating\Validation($validator, ['nested' => null]);
        $validator->expects($this->once())->method('beginValidate')->willReturn($validation);
        $validator->expects($this->once())->method('endValidate');

        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingInputFixtures::class, ['nested' => null]);

        self::assertSame('default-nested', $input->nested->value);
    }

    public function testBindSkipsAutowiredPropertiesAndKeepsInjectedValue(): void
    {
        $binder = $this->container->make(InputBinder::class);
        $validator = $this->container->get(ValidatorInterface::class);

        $input = $binder->bind(BindingAutowiredInputFixture::class, [
            'validator' => 'override-me',
            'value' => 'hello',
        ]);

        self::assertSame('hello', $input->value);
        self::assertSame($validator, $input->validator);
    }

    public function testBindThrowsExceptionForExcessiveNestedInputDepth(): void
    {
        $validator = $this->createMock(ValidatorInterface::class);
        $validation = new \Switon\Validating\Validation($validator, []);
        $validator->expects($this->once())->method('beginValidate')->willReturn($validation);
        $validator->expects($this->never())->method('endValidate');

        $binder = $this->createBinder($validator);

        $source = [];
        $cursor = &$source;
        for ($i = 0; $i < 11; $i++) {
            $cursor['child'] = [];
            $cursor = &$cursor['child'];
        }

        try {
            $binder->bind(BindingRecursiveInputFixture::class, $source);
            self::fail('Expected the nesting limit to reject this input.');
        } catch (InputBindingNestingDepthExceededException $e) {
            self::assertSame(400, $e->getStatusCode());
            self::assertStringContainsString('Input nesting depth exceeds maximum', $e->getMessage());
        }
    }

    public function testBindThrowsWhenArrayOfMinItemsNotSatisfied(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);

        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);

        $binder->bind(BindingTagsInputFixture::class, ['tags' => ['only-one']]);
    }

    public function testBindUsesMakerToInstantiateArrayOfMetadataWhenSet(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);

        $maker = $this->createMock(MakerInterface::class);
        $maker->expects($this->atLeastOnce())
            ->method('make')
            ->willReturnCallback(static function (string $name, array $parameters = []): mixed {
                if ($name === ArrayOf::class) {
                    return new ArrayOf(type: 'string', minItems: 2);
                }
                if ($name === BindingTagsInputFixture::class) {
                    return new BindingTagsInputFixture();
                }

                self::fail('Unexpected make: ' . $name);
            });

        $binder = new class ($validator, $maker) extends InputBinder {
            public function __construct(ValidatorInterface $validator, MakerInterface $maker)
            {
                $this->validator = $validator;
                $this->maker = $maker;
            }
        };

        $input = $binder->bind(BindingTagsInputFixture::class, ['tags' => ['a', 'b']]);

        self::assertSame(['a', 'b'], $input->tags);
    }

    public function testBindPopulatesNestedArrayObjectsAndKeepsElementShape(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
            'nestedList' => [
                ['value' => 'first'],
                ['value' => 'second'],
            ],
        ]);

        self::assertCount(2, $input->nestedList);
        self::assertSame('first', $input->nestedList[0]->value);
        self::assertSame('second', $input->nestedList[1]->value);
    }

    public function testBindThrowsWhenArrayOfExceedsMaxItems(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingInputFixtures::class, [
            'nestedList' => [
                ['value' => 'first'],
                ['value' => 'second'],
                ['value' => 'third'],
                ['value' => 'fourth'],
            ],
        ]);
    }

    public function testBindKeepsEmptyArrayDefaultForArrayOfProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
            'labels' => [],
        ]);

        self::assertSame([], $input->labels);
    }

    public function testArrayOfRejectsNullElementsAtTheirOriginalIndexes(): void
    {
        $binder = $this->container->make(InputBinder::class);
        try {
            $binder->bind(BindingInputFixtures::class, [
                'nested' => ['value' => 'nested'],
                'labels' => [null, 'alpha'],
                'looseNestedList' => [['value' => 'first'], null],
                'scores' => [9, 10, null],
            ]);
            self::fail('Expected an error for each null item.');
        } catch (ValidateFailedException $e) {
            self::assertSame(['labels.0', 'looseNestedList.1', 'scores.2'], array_keys($e->getErrors()));
        }
    }

    public function testNestedComparisonsUseRawSiblingsAndRestoreParentScope(): void
    {
        $binder = $this->container->make(InputBinder::class);
        $input = $binder->bind(BindingGroupFixture::class, [
            'pair' => ['code' => ' A ', 'repeat' => ' A '],
            'items' => [['code' => 'B', 'repeat' => 'B'], ['code' => 'C', 'repeat' => 'C']],
            'code' => 'parent',
            'repeat' => 'parent',
        ]);
        self::assertSame('A', $input->pair->code);
        self::assertSame('C', $input->items[1]->repeat);
        self::assertSame('parent', $input->repeat);
    }

    public function testNestedComparisonsCannotMatchAParentFieldInstead(): void
    {
        $binder = $this->container->make(InputBinder::class);
        try {
            $binder->bind(BindingGroupFixture::class, [
                'code' => 'parent',
                'repeat' => 'parent',
                'pair' => ['code' => 'A', 'repeat' => 'parent'],
                'items' => [['code' => 'B', 'repeat' => 'parent']],
            ]);
            self::fail('Expected errors at the nested paths.');
        } catch (ValidateFailedException $e) {
            self::assertSame(['pair.repeat', 'items.0.repeat'], array_keys($e->getErrors()));
        }
    }

    public function testBindRejectsNonArrayValueForArrayOfProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
            'labels' => 'oops',
        ]);
    }

    public function testBindRejectsNonArrayNestedItemForArrayOfProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
            'looseNestedList' => ['oops'],
        ]);
    }

    public function testBindRejectsScalarForNestedObjectProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingInputFixtures::class, [
            'nested' => 'not-an-array',
        ]);
    }

    public function testBindSetsNullableNestedPeerToNullWhenExplicitNullProvided(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
            'peer' => null,
        ]);

        self::assertNull($input->peer);
    }

    public function testBindAppliesPropertyNormalizerAttributeBeforeValidation(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingUpperTitleFixture::class, [
            'nested' => ['value' => 'nested'],
            'title' => 'hello',
        ]);

        self::assertSame('HELLO', $input->title);
    }

    public function testBindThrowsWhenRequiredArrayOfFieldIsMissing(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingRequiredListFixture::class, []);
    }

    public function testBindThrowsWhenNotEmptyConstraintFailsAfterType(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingNotEmptyCodeFixture::class, [
            'code' => '',
        ]);
    }

    public function testBindPopulatesArrayOfIntItems(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
            'scores' => [1, 2, 3],
        ]);

        self::assertSame([1, 2, 3], $input->scores);
    }

    public function testBindKeepsNullForMissingNullableArrayOfProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
        ]);

        self::assertNull($input->optionalList);
    }

    public function testBindThrowsWhenRequiredSlugFieldMissing(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingSlugRequiredFixture::class, [
            'nested' => ['value' => 'nested'],
        ]);
    }

    public function testBindThrowsWhenNormalizerClearsNonNullableScalar(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingNullNormalizedFixture::class, [
            'nested' => ['value' => 'nested'],
            'code' => 'any',
        ]);
    }

    public function testBindReportsNestedNormalizerFailureUnderFullPath(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        try {
            $binder->bind(BindingRejectingNestedFixture::class, [
                'nested' => ['code' => 'bad'],
            ]);
            self::fail('Expected validation failure.');
        } catch (ValidateFailedException $e) {
            self::assertSame(['nested.code' => 'rejected'], $e->getErrors());
        }
    }

    public function testBindThrowsForExplicitRequiredNullableFieldWhenNullIsProvided(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $this->expectException(ValidateFailedException::class);
        $binder->bind(BindingInputFixtures::class, [
            'nested' => ['value' => 'nested'],
            'requiredNullableLabel' => null,
        ]);
    }

    public function testProtectedHelpersHandleMissingAndInternalTypes(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $maker = $this->container->get(MakerInterface::class);

        $binder = new class ($validator, $maker) extends InputBinder {
            public function __construct(
                ValidatorInterface $validator,
                MakerInterface $maker
            ) {
                $this->validator = $validator;
                $this->maker = $maker;
            }

            public function shouldPopulate(string $type): bool
            {
                return $this->shouldPopulateNested($type);
            }

            public function arrayOf(ReflectionProperty $property): ?ArrayOf
            {
                return $this->getArrayOfAttribute($property);
            }

            public function itemType(ReflectionProperty $property): ?string
            {
                return $this->getArrayItemType($property);
            }

            public function populateRaw(ReflectionProperty $property, array $data): array
            {
                $validation = new \Switon\Validating\Validation($this->validator, []);

                return $this->populateArray($property, $data, $validation, 'items', 0);
            }

            public function validateCount(ReflectionProperty $property, array $data): void
            {
                $validation = new \Switon\Validating\Validation($this->validator, []);
                $this->validateArrayCount($property, $data, $validation, 'items');
            }
        };

        $childProperty = new ReflectionProperty(BindingInputFixtures::class, 'child');
        $labelsProperty = new ReflectionProperty(BindingInputFixtures::class, 'labels');

        self::assertTrue($binder->shouldPopulate(BindingNestedInput::class));
        self::assertFalse($binder->shouldPopulate(DateTime::class));
        self::assertFalse($binder->shouldPopulate('Switon\\Binding\\Tests\\Unit\\Fixtures\\MissingInputBinderClass'));
        self::assertNull($binder->arrayOf($childProperty));
        self::assertNull($binder->itemType($childProperty));
        self::assertSame('string', $binder->itemType($labelsProperty));
        $scoresProperty = new ReflectionProperty(BindingInputFixtures::class, 'scores');
        self::assertSame('int', $binder->itemType($scoresProperty));
        self::assertSame(['raw'], $binder->populateRaw($childProperty, ['raw']));
        $binder->validateCount($childProperty, ['raw']);
    }

    public function testBindNormalizesDateStringToTimestampForIntProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingDateIntInputFixture::class, [
            'createdAt' => '2024-01-02 03:04:05',
        ]);

        self::assertSame(strtotime('2024-01-02 03:04:05'), $input->createdAt);
    }

    public function testBindNormalizesDateStringToFormattedStringForStringProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingDateInputFixture::class, [
            'createdAt' => 1704067200,
        ]);

        self::assertSame(date('Y-m-d H:i:s', 1704067200), $input->createdAt);
    }

    public function testBindUsesArrayConstructorForRootValueObject(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingArrayConstructedBag::class, [
            'cwd' => '/tmp',
            'timeout' => 30,
        ]);

        self::assertSame(['cwd' => '/tmp', 'timeout' => 30], $input->all());
    }

    public function testBindUsesArrayConstructorForNestedProperty(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingArrayConstructedInputFixture::class, [
            'name' => 'grep',
            'extra' => ['cwd' => '/tmp', 'timeout' => 30],
        ]);

        self::assertSame('grep', $input->name);
        self::assertNotNull($input->extra);
        self::assertSame(['cwd' => '/tmp', 'timeout' => 30], $input->extra->all());
    }

    public function testBindUsesArrayConstructorForEmptyNestedObject(): void
    {
        $validator = $this->container->get(ValidatorInterface::class);
        $binder = $this->createBinder($validator);

        $input = $binder->bind(BindingArrayConstructedInputFixture::class, [
            'name' => 'grep',
            'extra' => [],
        ]);

        self::assertSame('grep', $input->name);
        self::assertNotNull($input->extra);
        self::assertSame([], $input->extra->all());
    }
}

class BindingRecursiveInputFixture
{
    public ?BindingRecursiveInputFixture $child = null;
}
