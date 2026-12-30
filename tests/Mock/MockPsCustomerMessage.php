<?php

declare(strict_types=1);

namespace MyParcelNL\PrestaShop\Tests\Mock;

use CustomerThread;
use ObjectModel;

abstract class MockPsCustomerMessage extends ObjectModel
{
    /**
     * Returns the messages of each customer thread of the order, as PrestaShop does.
     *
     * @param  int $orderId
     *
     * @return array
     */
    public static function getMessagesByOrderId(int $orderId): array
    {
        $threadIds = CustomerThread::findBy(['id_order' => $orderId])
            ->map(static function (ObjectModel $thread) {
                return (int) $thread->id;
            })
            ->all();

        return MockPsObjectModels::getByClass(static::class)
            ->filter(static function (ObjectModel $message) use ($threadIds) {
                return in_array((int) $message->id_customer_thread, $threadIds, true);
            })
            ->map(static function (ObjectModel $message) {
                return array_replace($message->toArray(), ['id_customer_message' => (string) $message->id]);
            })
            ->values()
            ->all();
    }
}
