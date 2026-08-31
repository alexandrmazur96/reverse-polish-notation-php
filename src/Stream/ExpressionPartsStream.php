<?php

declare(strict_types=1);

namespace Rpn\Stream;

use Generator;
use IteratorAggregate;
use Override;
use Rpn\Operands\OperandInterface;
use Rpn\Operators\OperatorInterface;
use Traversable;

use function count;
use function is_array;
use function iterator_to_array;

/** @implements IteratorAggregate<int, OperatorInterface|OperandInterface> */
final class ExpressionPartsStream implements IteratorAggregate
{
    /** @var array<int, OperatorInterface|OperandInterface> */
    private array $buffer;

    /** @var Generator<int, OperatorInterface|OperandInterface, mixed, void>|null */
    private ?Generator $sourceIterator;

    private bool $sourceInitialized = false;

    private bool $sourceExhausted = false;

    /** @param iterable<int, OperatorInterface|OperandInterface> $source */
    public function __construct(iterable $source)
    {
        if (is_array($source)) {
            $this->buffer = $source;
            $this->sourceIterator = null;
            $this->sourceExhausted = true;
            return;
        }

        $this->buffer = [];
        $this->sourceIterator = (static function () use ($source): Generator {
            foreach ($source as $item) {
                yield $item;
            }
        })();
    }

    /** @param iterable<int, OperatorInterface|OperandInterface> $source */
    public static function of(iterable $source): self
    {
        return new self($source);
    }

    /** @return Traversable<int, OperatorInterface|OperandInterface> */
    #[Override]
    public function getIterator(): Traversable
    {
        yield from $this->buffer;

        if ($this->sourceExhausted) {
            return;
        }

        $sourceIterator = $this->sourceIterator;
        if ($sourceIterator === null) {
            return;
        }

        if (!$this->sourceInitialized) {
            $sourceIterator->rewind();
            $this->sourceInitialized = true;
        }

        while ($sourceIterator->valid()) {
            /** @var OperatorInterface|OperandInterface $item */
            $item = $sourceIterator->current();
            $key = count($this->buffer);
            $this->buffer[] = $item;
            $sourceIterator->next();

            yield $key => $item;
        }

        $this->sourceIterator = null;
        $this->sourceExhausted = true;
    }

    /** @return array{source: array<int, OperatorInterface|OperandInterface>} */
    public function __serialize(): array
    {
        if (!$this->sourceExhausted) {
            iterator_to_array($this->getIterator(), false);
        }

        return ['source' => $this->buffer];
    }

    /** @param array{source: array<int, OperatorInterface|OperandInterface>} $data */
    public function __unserialize(array $data): void
    {
        $this->buffer = $data['source'];
        $this->sourceIterator = null;
        $this->sourceInitialized = true;
        $this->sourceExhausted = true;
    }
}
