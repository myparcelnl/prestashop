<?php

declare(strict_types=1);

namespace MyParcelNL\PrestaShop\Pdk\Order\Repository;

use Context;
use Customer;
use CustomerMessage;
use CustomerThread;
use DateTimeImmutable;
use Employee;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderNoteCollection;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderRepositoryInterface;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\PdkOrderNote;
use MyParcelNL\Pdk\App\Order\Repository\AbstractPdkOrderNoteRepository;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Fulfilment\Model\OrderNote;
use MyParcelNL\Pdk\Storage\Contract\StorageInterface;
use MyParcelNL\PrestaShop\Contract\PsOrderServiceInterface;
use Order;
use PrestaShopCollection;
use RuntimeException;
use Throwable;
use Tools;

final class PsPdkOrderNoteRepository extends AbstractPdkOrderNoteRepository
{
    /**
     * @var \MyParcelNL\Pdk\App\Order\Contract\PdkOrderRepositoryInterface
     */
    private $pdkOrderRepository;

    /**
     * @var \MyParcelNL\PrestaShop\Contract\PsOrderServiceInterface
     */
    private $psOrderService;

    /**
     * @param  \MyParcelNL\Pdk\Storage\Contract\StorageInterface              $storage
     * @param  \MyParcelNL\Pdk\App\Order\Contract\PdkOrderRepositoryInterface $pdkOrderRepository
     * @param  \MyParcelNL\PrestaShop\Contract\PsOrderServiceInterface        $psOrderService
     */
    public function __construct(
        StorageInterface            $storage,
        PdkOrderRepositoryInterface $pdkOrderRepository,
        PsOrderServiceInterface     $psOrderService
    ) {
        parent::__construct($storage);
        $this->psOrderService     = $psOrderService;
        $this->pdkOrderRepository = $pdkOrderRepository;
    }

    /**
     * Adds the note as a private message to the customer thread of its order. Skips a note that the order already
     * has: PrestaShop gives each message its own id, so the PDK cannot recognise a note that it added before.
     *
     * @param  \MyParcelNL\Pdk\App\Order\Model\PdkOrderNote $note
     *
     * @return void
     * @throws \PrestaShopException
     * @throws \RuntimeException
     */
    public function add(PdkOrderNote $note): void
    {
        /** @var null|\Order $order */
        $order = $this->psOrderService->get((int) $note->orderIdentifier);

        if (! $order) {
            throw new RuntimeException(sprintf('Order "%s" could not be found', $note->orderIdentifier));
        }

        if ($this->hasMessage($order, (string) $note->note)) {
            return;
        }

        $customerMessage = new CustomerMessage();

        $customerMessage->id_customer_thread = $this->getCustomerThreadId($order);
        $customerMessage->id_employee        = $this->getAuthorId();
        $customerMessage->message            = $note->note;
        $customerMessage->private            = true;

        // save() runs the hook that sends the notes of the order to MyParcel. The hook must read the new message, so
        // the cache of getFromOrder() is cleared first.
        $this->storage->delete($this->getKeyPrefix() . $order->id);

        $customerMessage->save();
    }

    /**
     * @param  \MyParcelNL\Pdk\App\Order\Model\PdkOrder $order
     *
     * @return \MyParcelNL\Pdk\App\Order\Collection\PdkOrderNoteCollection
     * @throws \Exception
     */
    public function getFromOrder(PdkOrder $order): PdkOrderNoteCollection
    {
        $notes = $this->psOrderService->getOrderNotes($order->externalIdentifier);

        return $this->retrieve($order->externalIdentifier, function () use ($notes, $order) {
            $collection = new PdkOrderNoteCollection($notes ?? []);
            $messages   = CustomerMessage::getMessagesByOrderId((int) $order->externalIdentifier);

            $customerNotes = (new Collection($messages))
                ->map(function (array $customerNote) use ($order) {
                    $author = '0' === ($customerNote['id_employee'] ?? '0')
                        ? OrderNote::AUTHOR_CUSTOMER
                        : OrderNote::AUTHOR_WEBSHOP;

                    return [
                        'apiIdentifier'      => null,
                        'externalIdentifier' => $customerNote['id_customer_message'],
                        'note'               => $customerNote['message'],
                        'author'             => $author,
                        'createdAt'          => $this->getDate(
                            $customerNote['date_add'] ?? null,
                            $order->orderDate
                        ),
                        'updatedAt'          => $this->getDate(
                            $customerNote['date_upd'] ?? null,
                            $order->orderDate
                        ),
                    ];
                });

            return new PdkOrderNoteCollection($customerNotes->mergeByKey($collection, 'externalIdentifier'));
        });
    }

    /**
     * @param  \MyParcelNL\Pdk\App\Order\Model\PdkOrderNote $note
     *
     * @return void
     * @throws \Exception
     */
    public function update(PdkOrderNote $note): void
    {
        if (! $note->orderIdentifier) {
            throw new RuntimeException('Order identifier is missing');
        }

        $this->updateMany(new PdkOrderNoteCollection([$note]));
    }

    /**
     * @param  \MyParcelNL\Pdk\App\Order\Collection\PdkOrderNoteCollection $notes
     *
     * @return void
     * @throws \Exception
     */
    public function updateMany(PdkOrderNoteCollection $notes): void
    {
        $pdkOrder      = $this->pdkOrderRepository->get($notes->first()->orderIdentifier);
        $existingNotes = $this->getFromOrder($pdkOrder);

        /** @var PdkOrderNoteCollection $mergedNotes */
        $mergedNotes = $existingNotes->mergeByKey($notes, 'externalIdentifier');

        $this->psOrderService->updateOrderNotes($pdkOrder->externalIdentifier, $mergedNotes->toStorableArray());

        // Invalidate cache
        $this->storage->delete($this->getKeyPrefix() . $pdkOrder->externalIdentifier);
    }

    /**
     * @return string
     */
    protected function getKeyPrefix(): string
    {
        return self::class;
    }

    /**
     * Returns the id of the employee that PrestaShop shows as the author of a note.
     *
     * @return int
     * @throws \PrestaShopException
     */
    private function getAuthorId(): int
    {
        $employee = Context::getContext()->employee;

        if ($employee && $employee->id) {
            return (int) $employee->id;
        }

        // A webhook has no employee. PrestaShop and the PDK read a message without an employee as a message from
        // the customer, so such a note gets the first active super admin as its author.
        $superAdmin = (new PrestaShopCollection(Employee::class))
            ->where('id_profile', '=', _PS_ADMIN_PROFILE_)
            ->where('active', '=', 1)
            ->getFirst();

        return $superAdmin ? (int) $superAdmin->id : 0;
    }

    /**
     * Returns the id of the thread of the order and its customer, and creates the thread when there is none.
     *
     * @param  \Order $order
     *
     * @return int
     * @throws \PrestaShopException
     * @throws \RuntimeException
     */
    private function getCustomerThreadId(Order $order): int
    {
        // The order page of the back office shows only a thread with the order and the customer of the order.
        $existing = (new PrestaShopCollection(CustomerThread::class))
            ->where('id_order', '=', (int) $order->id)
            ->where('id_customer', '=', (int) $order->id_customer)
            ->getFirst();

        if ($existing) {
            return (int) $existing->id;
        }

        $thread = new CustomerThread();

        $thread->id_contact  = 0;
        $thread->id_customer = (int) $order->id_customer;
        $thread->id_shop     = (int) $order->id_shop;
        $thread->id_order    = (int) $order->id;
        $thread->id_lang     = (int) $order->id_lang;
        $thread->email       = (new Customer((int) $order->id_customer))->email;
        // PrestaShop core opens a new thread as "open". A note is no question from the customer, so it must not
        // show as an open conversation in the customer service inbox. CustomerThreadStatus::CLOSED holds this value,
        // but that class is not in PrestaShop 1.7.6.
        $thread->status = 'closed';
        $thread->token  = Tools::passwdGen(12);

        if (! $thread->add()) {
            throw new RuntimeException(sprintf('Customer thread for order "%s" could not be created', $order->id));
        }

        return (int) $thread->id;
    }

    /**
     * Checks if the order has a message with this text, in the form in which PrestaShop stores it.
     *
     * @param  \Order $order
     * @param  string $message
     *
     * @return bool
     */
    private function hasMessage(Order $order, string $message): bool
    {
        $existing = CustomerMessage::getMessagesByOrderId((int) $order->id) ?: [];

        // PrestaShop purifies the text of a message when it saves it, for example "&" becomes "&amp;".
        return in_array(Tools::purifyHTML($message), array_column($existing, 'message'), true);
    }

    /**
     * @param  null|string             $date
     * @param  null|\DateTimeImmutable $fallback
     *
     * @return string
     */
    private function getDate(?string $date, ?DateTimeImmutable $fallback = null): string
    {
        try {
            $resolvedDate = new DateTimeImmutable($date);
        } catch (Throwable $e) {
            $resolvedDate = $fallback ?? new DateTimeImmutable();
        }

        return $resolvedDate->format(Pdk::get('defaultDateFormat'));
    }
}
