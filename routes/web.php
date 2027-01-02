<?php

use App\Http\Controllers\AccountMessageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordConfirmationController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerMergeController;
use App\Http\Controllers\CustomerNamesController;
use App\Http\Controllers\CustomerSearchController;
use App\Http\Controllers\DayController;
use App\Http\Controllers\DebtorController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FreezeItemController;
use App\Http\Controllers\OldDebtController;
use App\Http\Controllers\PasskeyController;
use App\Http\Controllers\PaymentAccountController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PriceItemController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReversalController;
use App\Http\Controllers\SocketController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\TransferVerificationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPasswordController;
use App\Http\Controllers\UserStatusController;
use App\Http\Controllers\WorkController;
use App\Http\Controllers\WorkGroupController;
use App\Models\CustomerMerge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::get('/', [DayController::class, 'today'])->name('day.today');
    Route::get('/day/{date}', [DayController::class, 'show'])->where('date', '\d{4}-\d{2}-\d{2}')->name('day.show');

    Route::post('/work', [WorkController::class, 'store'])->name('work.store');
    Route::post('/work/group', WorkGroupController::class)->name('work.group');
    Route::post('/payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::post('/transactions/{transaction}/reverse', [ReversalController::class, 'store'])->name('transactions.reverse');

    Route::get('/debtors', [DebtorController::class, 'index'])->name('debtors.index');
    Route::get('/debtors/export', [DebtorController::class, 'export'])->middleware('can:export-debtors')->name('debtors.export');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('can:view-reports')->name('reports.index');
    Route::get('/transfers', [TransferController::class, 'index'])->name('transfers.index');

    Route::get('/freezer', [FreezeItemController::class, 'index'])->name('freezer.index');
    Route::post('/freezer', [FreezeItemController::class, 'store'])->name('freezer.store');
    Route::post('/freezer/{freezeItem}/pickup', [FreezeItemController::class, 'pickUp'])->name('freezer.pickup');
    Route::delete('/freezer/{freezeItem}', [FreezeItemController::class, 'destroy'])->name('freezer.destroy');

    Route::get('/sockets', [SocketController::class, 'index'])->name('sockets.index');
    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::post('/customers/{customer}/sockets', [DeviceController::class, 'assign'])->name('devices.assign');
    Route::patch('/devices/{device}/move', [DeviceController::class, 'move'])->name('devices.move');
    Route::patch('/devices/{device}/ready', [DeviceController::class, 'ready'])->name('devices.ready');
    Route::post('/devices/{device}/pickup', [DeviceController::class, 'pickUp'])->name('devices.pickup');
    Route::patch('/devices/{device}/put-back', [DeviceController::class, 'putBack'])->name('devices.put-back');

    Route::middleware('can:draw-shop')->group(function () {
        Route::get('/sockets/edit', [SocketController::class, 'edit'])->name('sockets.edit');
        Route::put('/sockets', [SocketController::class, 'update'])->name('sockets.update');
    });

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Fingerprint sign-in (laravel/passkeys registers its own endpoints): managing it asks for the password first.
    Route::get('/confirm-password', [PasswordConfirmationController::class, 'create'])->name('password.confirm');
    Route::post('/confirm-password', [PasswordConfirmationController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/fingerprint', [PasskeyController::class, 'index'])->middleware('password.confirm')->name('passkeys.index');

    Route::get('/customers/search', CustomerSearchController::class)->name('customers.search');
    Route::get('/customers/names', CustomerNamesController::class)->name('customers.names');
    Route::get('/customers/{customer}/message', AccountMessageController::class)->name('customers.message');
    Route::patch('/customers/{customer}/permanent', [CustomerController::class, 'makePermanent'])->name('customers.make-permanent');

    // A page left open on a name that was merged since leads to who they are now.
    $merged = fn (Request $request) => to_route('customers.show', CustomerMerge::where('old_id', $request->route('customer'))->firstOrFail()->customer_id);

    Route::middleware('can:merge-customers')->group(function () use ($merged) {
        Route::get('/customers/{customer}/merge', [CustomerMergeController::class, 'create'])->name('customers.merge')->missing($merged);
        Route::post('/customers/{customer}/merge', [CustomerMergeController::class, 'store'])->missing($merged);
    });

    Route::resource('customers', CustomerController::class)->missing($merged);

    Route::middleware('can:manage-users')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');

        Route::get('/users/{user}/password', [UserPasswordController::class, 'edit'])->name('users.password.edit');
        Route::put('/users/{user}/password', [UserPasswordController::class, 'update'])->name('users.password.update');

        Route::patch('/users/{user}/deactivate', [UserStatusController::class, 'deactivate'])->name('users.deactivate');
        Route::patch('/users/{user}/activate', [UserStatusController::class, 'activate'])->name('users.activate');
    });

    Route::middleware('can:manage-prices')->group(function () {
        Route::resource('prices', PriceItemController::class)->except('show');
        Route::patch('/prices/{price}/toggle', [PriceItemController::class, 'toggle'])->name('prices.toggle');
        Route::patch('/prices/{price}/move/{direction}', [PriceItemController::class, 'move'])
            ->whereIn('direction', ['up', 'down'])
            ->name('prices.move');
    });

    Route::middleware('can:manage-payment-accounts')->group(function () {
        Route::resource('payment-accounts', PaymentAccountController::class)
            ->except('show')
            ->parameters(['payment-accounts' => 'account']);
        Route::patch('/payment-accounts/{account}/toggle', [PaymentAccountController::class, 'toggle'])->name('payment-accounts.toggle');
    });

    Route::middleware('can:manage-expenses')->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::post('/expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->name('expenses.cancel');
    });

    Route::middleware('can:move-old-debts')->group(function () {
        Route::get('/old-debts', [OldDebtController::class, 'index'])->name('old-debts.index');
        Route::post('/old-debts', [OldDebtController::class, 'store'])->name('old-debts.store');
    });

    Route::middleware('can:verify-transfers')->group(function () {
        Route::patch('/transfers/{transaction}/verify', [TransferVerificationController::class, 'store'])->name('transfers.verify');
        Route::delete('/transfers/{transaction}/verify', [TransferVerificationController::class, 'destroy'])->name('transfers.unverify');
    });
});
