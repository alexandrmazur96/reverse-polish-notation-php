<?php

declare(strict_types=1);

namespace Rpn\Tests;

use Generator;
use Rpn\Exceptions\InvalidExpressionException;
use Rpn\Exceptions\InvalidOperatorArgumentException;
use Rpn\Exceptions\InvalidVariableException;
use Rpn\Exceptions\UndefinedVariableException;
use Rpn\Expression;
use Rpn\Operands\Number;
use Rpn\Operators\Math\Addition;
use Rpn\Operators\Math\Multiplication;
use Rpn\Stream\ExpressionPartsStream;
use Throwable;

use function serialize;
use function unserialize;

final class StreamSerializationTest extends TestCase
{
    /**
     * @throws InvalidExpressionException
     * @throws InvalidOperatorArgumentException
     * @throws InvalidVariableException
     * @throws UndefinedVariableException
     */
    public function testSerialize(): void
    {
        $streamSource = static function (): Generator {
            yield new Number(10);
            yield new Number(20);
            yield new Number(30);
            yield new Multiplication();
            yield new Addition();
        };

        $expression = new Expression();
        $stream = new ExpressionPartsStream($streamSource());

        $this->assertEquals(610, $expression->evaluate($stream)->value());

        $serialized = serialize($stream);
        $unserializedStream = unserialize($serialized, ['allowed_classes' => true]);

        $this->assertInstanceOf(ExpressionPartsStream::class, $unserializedStream);
        $this->assertEquals(610, $expression->evaluate($unserializedStream)->value());
    }

    /**
     * @throws InvalidExpressionException
     * @throws InvalidOperatorArgumentException
     * @throws InvalidVariableException
     * @throws UndefinedVariableException
     */
    public function testSerializeGeneratorNotDrained(): void
    {
        $streamSource = static function (): Generator {
            yield new Number(10);
            yield new Number(20);
            yield new Number(30);
            yield new Multiplication();
            yield new Addition();
        };

        $expression = new Expression();

        $stream = new ExpressionPartsStream($streamSource());
        $serialized = serialize($stream);
        unset($stream);
        $unserializedStream = unserialize($serialized, ['allowed_classes' => true]);
        $this->assertInstanceOf(ExpressionPartsStream::class, $unserializedStream);
        $this->assertEquals(610, $expression->evaluate($unserializedStream)->value());
    }

    public function testEmptyGeneratorRemainsReplayable(): void
    {
        $source = static function (): Generator {
            yield from [];
        };
        $stream = new ExpressionPartsStream($source());
        $failures = [];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                (new Expression())->evaluate($stream);
            } catch (Throwable $exception) {
                $failures[] = [$exception::class, $exception->getMessage()];
            }
        }

        $expectedFailure = [InvalidExpressionException::class, 'Too many operands remaining.'];
        $this->assertSame([$expectedFailure, $expectedFailure], $failures);
    }

    public function testPartiallyConsumedGeneratorReplaysFromTheBeginning(): void
    {
        $source = static function (): Generator {
            yield new Number(10);
            yield new Number(20);
        };
        $stream = new ExpressionPartsStream($source());

        foreach ($stream as $item) {
            $this->assertEquals(new Number(10), $item);
            break;
        }

        $this->assertEquals([new Number(10), new Number(20)], iterator_to_array($stream, false));
    }
}
