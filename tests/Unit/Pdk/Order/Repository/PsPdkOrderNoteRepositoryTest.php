<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\PrestaShop\Pdk\Order\Repository;

use Context;
use Customer;
use CustomerMessage;
use CustomerThread;
use Employee;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderNoteRepositoryInterface;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\PdkOrderNote;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\PrestaShop\Entity\MyparcelnlOrderData;
use MyParcelNL\PrestaShop\Tests\Uses\UsesMockPsPdkInstance;
use Order;
use RuntimeException;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;
use function MyParcelNL\PrestaShop\psFactory;

usesShared(new UsesMockPsPdkInstance());

function addNote(int $orderId, string $text = 'Barcode: 3SMYPA000000001'): void
{
    /** @var \MyParcelNL\Pdk\App\Order\Contract\PdkOrderNoteRepositoryInterface $repository */
    $repository = Pdk::get(PdkOrderNoteRepositoryInterface::class);

    $repository->add(
        new PdkOrderNote([
            'externalIdentifier' => 'barcode-1',
            'orderIdentifier'    => (string) $orderId,
            'author'             => 'pdk',
            'note'               => $text,
        ])
    );
}

function createThread(int $orderId, int $customerId, ?int $id = null): CustomerThread
{
    $thread = new CustomerThread();

    if ($id) {
        $thread->id = $id;
    }

    $thread->id_order    = $orderId;
    $thread->id_customer = $customerId;
    $thread->add();

    return $thread;
}

function createEmployee(int $id, int $profileId, bool $active): void
{
    $employee = new Employee();

    $employee->id         = $id;
    $employee->id_profile = $profileId;
    $employee->active     = $active;
    $employee->add();
}

afterEach(function () {
    Context::getContext()->employee = null;
});

it('adds a note to a new thread of its order, not to the thread with the id of the order', function () {
    psFactory(Customer::class)
        ->withId(7)
        ->withEmail('customer@example.com')
        ->store();
    psFactory(Order::class)
        ->withId(12)
        ->withIdCustomer(7)
        ->withIdShop(3)
        ->withIdLang(2)
        ->store();

    // The thread of another order, with the same id as the order of the note.
    $otherThread = createThread(99, 8, 12);

    addNote(12);

    $thread  = CustomerThread::firstWhere(['id_order' => 12]);
    $message = CustomerMessage::first();

    expect($thread)
        ->not->toBeNull()
        ->and($thread->id)
        ->not->toBe($otherThread->id)
        ->and($thread->id_customer)
        ->toBe(7)
        ->and($thread->status)
        ->toBe('closed')
        // PrestaShop does not save a thread without a language, a contact and a token.
        ->and($thread->id_lang)
        ->toBe(2)
        ->and($thread->id_contact)
        ->toBe(0)
        ->and($thread->token)
        ->toMatch('/^\\w{12}$/')
        ->and($thread->id_shop)
        ->toBe(3)
        ->and($thread->email)
        ->toBe('customer@example.com')
        ->and(CustomerMessage::all())
        ->toHaveCount(1)
        ->and($message->id_customer_thread)
        ->toBe($thread->id)
        ->and($message->message)
        ->toBe('Barcode: 3SMYPA000000001')
        ->and($message->private)
        ->toBeTrue()
        ->and(CustomerMessage::getMessagesByOrderId(99))
        ->toBeEmpty();
});

it('adds a note to the existing thread of its order', function () {
    psFactory(Order::class)
        ->withId(12)
        ->withIdCustomer(7)
        ->store();

    createThread(98, 7);
    // The back office does not show a thread of the order that has another customer.
    createThread(12, 8);
    $thread = createThread(12, 7);

    addNote(12);

    expect(CustomerThread::all())
        ->toHaveCount(3)
        ->and(CustomerMessage::first()->id_customer_thread)
        ->toBe($thread->id);
});

it('sets the employee of the context as the author of a note', function () {
    psFactory(Order::class)
        ->withId(12)
        ->store();

    Context::getContext()->employee = (object) ['id' => 5];

    addNote(12);

    expect(CustomerMessage::first()->id_employee)->toBe(5);
});

it('sets the first active super admin as the author when the context has no employee', function () {
    psFactory(Order::class)
        ->withId(12)
        ->store();

    createEmployee(2, _PS_ADMIN_PROFILE_, false);
    createEmployee(3, 4, true);
    createEmployee(4, _PS_ADMIN_PROFILE_, true);

    addNote(12);

    expect(CustomerMessage::first()->id_employee)->toBe(4);
});

it('adds a note without an employee when the shop has no active super admin', function () {
    psFactory(Order::class)
        ->withId(12)
        ->store();

    addNote(12);

    expect(CustomerMessage::first()->id_employee)->toBe(0);
});

it('recognises a note that PrestaShop stored with escaped characters', function () {
    psFactory(Order::class)
        ->withId(12)
        ->withIdCustomer(7)
        ->store();

    $thread = createThread(12, 7);

    $stored                     = new CustomerMessage();
    $stored->id_customer_thread = $thread->id;
    $stored->message            = 'Track &amp; Trace: 3SMYPA000000001';
    $stored->add();

    addNote(12, 'Track & Trace: 3SMYPA000000001');

    expect(CustomerMessage::all())->toHaveCount(1);
});

it('adds the same note to an order only once', function () {
    psFactory(Order::class)
        ->withId(12)
        ->store();

    addNote(12);
    addNote(12);
    addNote(12, 'Barcode: 3SMYPA000000002');

    expect(CustomerThread::all())
        ->toHaveCount(1)
        ->and(array_column(CustomerMessage::getMessagesByOrderId(12), 'message'))
        ->toBe(['Barcode: 3SMYPA000000001', 'Barcode: 3SMYPA000000002']);
});

it('returns a new note from the notes of its order', function () {
    psFactory(Order::class)
        ->withId(12)
        ->store();
    factory(MyparcelnlOrderData::class)
        ->withOrderId(12)
        ->withData(json_encode([]))
        ->store();

    /** @var \MyParcelNL\Pdk\App\Order\Contract\PdkOrderNoteRepositoryInterface $repository */
    $repository = Pdk::get(PdkOrderNoteRepositoryInterface::class);
    $order      = new PdkOrder(['externalIdentifier' => '12']);

    // Fills the cache of the notes of the order.
    $before = $repository->getFromOrder($order);

    addNote(12);

    expect($before->all())
        ->toBeEmpty()
        ->and($repository->getFromOrder($order)->pluck('note')->all())
        ->toBe(['Barcode: 3SMYPA000000001']);
});

it('throws an exception when the order of a note does not exist', function () {
    addNote(404);
})->throws(RuntimeException::class, 'Order "404" could not be found');
