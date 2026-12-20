<?php
declare(strict_types=1);

namespace App\Model\Behavior;

use App\Model\Exception\InvalidDateTimeException;
use ArrayObject;
use Cake\Chronos\Chronos;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use DateMalformedStringException;
use DateTimeInterface;

/**
 * Validate plugin date and time values before CakePHP marshals them.
 *
 * CakePHP's DateTimeType converts a malformed value to null. That makes an
 * invalid upload value indistinguishable from an intentional null. This
 * behavior rejects malformed values and normalizes valid values to UTC.
 *
 * This behavior is not the CakePHP TimestampBehavior. TimestampBehavior sets
 * lifecycle fields, such as created_at, immediately before a model save.
 */
class StrictDateTimeBehavior extends Behavior
{
    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'fields' => [],
    ];

    /**
     * Normalize configured date and time values before entity marshalling.
     *
     * @param \Cake\Event\EventInterface $event Model event.
     * @param \ArrayObject<string, mixed> $data Entity data.
     * @param \ArrayObject<string, mixed> $options Marshaller options.
     * @return void
     */
    public function beforeMarshal(
        EventInterface $event,
        ArrayObject $data,
        ArrayObject $options,
    ): void {
        foreach ((array)$this->getConfig('fields') as $field) {
            if (!isset($data[$field]) || $data[$field] === null) {
                continue;
            }

            $value = $data[$field];
            if ($value instanceof DateTimeInterface) {
                $data[$field] = Chronos::instance($value)->setTimezone('UTC');

                continue;
            }

            if (!is_string($value)) {
                throw new InvalidDateTimeException((string)$field);
            }

            try {
                $data[$field] = Chronos::parse($value)->setTimezone('UTC');
            } catch (DateMalformedStringException) {
                throw new InvalidDateTimeException((string)$field);
            }
        }
    }
}
