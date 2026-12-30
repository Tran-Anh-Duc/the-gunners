<?php

use App\Services\WarehouseDocumentService;
use App\Support\BusinessContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require Application::inferBasePath().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

DB::purge();
DB::reconnect();

[$operation, $documentId, $businessId, $ownerId, $directory, $workerLabel] = array_pad(array_slice($argv, 1), 6, null);
$documentId = (int) $documentId;
$businessId = (int) $businessId;
$ownerId = (int) $ownerId;
$readyPath = $directory.'/ready-'.($workerLabel ?: $operation);
$releasePath = $directory.'/release';

try {
    auth()->loginUsingId($ownerId);
    app(BusinessContext::class)->resolveBusinessId($businessId);

    if ($operation === 'claim-wait') {
        $token = app(\App\Repositories\WarehouseDocumentRepository::class)
            ->claimInventoryProcessing($documentId);
        file_put_contents($directory.'/claim.json', json_encode([
            'token' => $token,
            'document_id' => $documentId,
            'status' => DB::table('warehouse_documents')->where('id', $documentId)->value('status'),
            'inventory_status' => DB::table('warehouse_documents')->where('id', $documentId)->value('inventory_status'),
        ], JSON_THROW_ON_ERROR));
        touch($readyPath);
        waitForRelease($releasePath);

        $leaseResult = 'valid';
        try {
            app(\App\Repositories\WarehouseDocumentRepository::class)
                ->assertInventoryProcessingLease($documentId, (string) $token);
        } catch (\RuntimeException $exception) {
            $leaseResult = 'fenced';
        }

        emit([
            'operation' => $operation,
            'result' => 'success',
            'lease_result' => $leaseResult,
            'token' => $token,
            'expected_exit_code' => 0,
        ]);
        exit(0);
    }

    touch($readyPath);
    waitForRelease($releasePath);

    $service = app(WarehouseDocumentService::class);
    if ($operation === 'delete') {
        $result = $service->deleteDraft($documentId, ['business_id' => $businessId]) === null
            ? 'conflict'
            : 'success';
    } elseif ($operation === 'confirm') {
        Queue::fake();
        $service->confirm($documentId);
        $result = 'success';
    } elseif ($operation === 'cancel') {
        $service->cancel($documentId);
        $result = 'success';
    } else {
        throw new InvalidArgumentException('Unknown worker operation: '.$operation);
    }

    DB::purge();
    DB::reconnect();
    $observed = [
        'document_status' => DB::table('warehouse_documents')->where('id', $documentId)->value('status'),
        'inventory_status' => DB::table('warehouse_documents')->where('id', $documentId)->value('inventory_status'),
    ];
    if ($operation === 'cancel') {
        $observed['source_count'] = DB::table('inventory_stock_movements')
            ->where('source_type', 'warehouse_document')
            ->where('source_id', $documentId)
            ->count();
        $observed['reversal_count'] = DB::table('inventory_stock_movements')
            ->where('source_type', 'warehouse_document_reversal')
            ->where('source_id', $documentId)
            ->count();
    }

    emit([
        'operation' => $operation,
        'result' => $result,
        'observed' => $observed,
        'expected_exit_code' => 0,
    ]);
    exit(0);
} catch (\DomainException $exception) {
    emit([
        'operation' => $operation,
        'result' => 'conflict',
        'exception_class' => $exception::class,
        'exception_message' => $exception->getMessage(),
        'expected_exit_code' => 0,
    ]);
    exit(0);
} catch (ModelNotFoundException $exception) {
    emit([
        'operation' => $operation,
        'result' => 'not_found',
        'exception_class' => $exception::class,
        'exception_message' => $exception->getMessage(),
        'expected_exit_code' => 0,
    ]);
    exit(0);
} catch (Throwable $exception) {
    emit([
        'operation' => $operation,
        'result' => 'exception',
        'exception_class' => $exception::class,
        'exception_message' => $exception->getMessage(),
        'expected_exit_code' => 1,
    ]);
    exit(1);
}

function waitForRelease(string $path): void
{
    $deadline = microtime(true) + 10;
    while (! file_exists($path) && microtime(true) < $deadline) {
        usleep(10000);
    }

    if (! file_exists($path)) {
        throw new RuntimeException('Worker release barrier timed out.');
    }
}

function emit(array $payload): void
{
    fwrite(STDOUT, json_encode($payload, JSON_THROW_ON_ERROR).PHP_EOL);
}
