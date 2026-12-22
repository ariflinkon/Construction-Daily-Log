<?php

namespace App\Http\Middleware;

use App\Modules\Companies\Tenant;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** The same create request sent twice gives one record and the same answer. Needed because a phone often loses the answer. */
class Idempotent
{
    /** A request that never finished stops blocking its key after this. */
    private const STUCK_SECONDS = 90;

    public function __construct(private Tenant $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[\w.:-]{8,100}$/', $key)) {
            throw new ApiException('IDEMPOTENCY_KEY_REQUIRED');
        }
        $row = ['user_id' => $request->user()->id, 'company_id' => $this->tenant->idOrFail(), 'key' => $key];
        $hash = hash('sha256', $request->method()."\n".$request->path()."\n".$request->getContent());
        DB::table('idempotency_keys')->where($row)->whereNull('status')->where('created_at', '<', now()->subSeconds(self::STUCK_SECONDS))->delete();
        if (DB::table('idempotency_keys')->insertOrIgnore($row + ['request_hash' => $hash, 'created_at' => now()]) === 0) {
            $first = DB::table('idempotency_keys')->where($row)->first();
            if ($first !== null && $first->request_hash !== $hash) {
                throw new ApiException('IDEMPOTENCY_MISMATCH');
            }
            if ($first?->status === null) {
                throw new ApiException('REQUEST_IN_PROGRESS');
            }

            return JsonResponse::fromJsonString(Crypt::decryptString($first->response), $first->status, ['Idempotency-Replayed' => 'true']);
        }
        try {
            $response = $next($request);
        } catch (Throwable $error) {
            DB::table('idempotency_keys')->where($row)->delete();
            throw $error;
        }
        // A refusal is not kept, so the person can correct the cause and send the same thing again.
        $response->isSuccessful()
            ? DB::table('idempotency_keys')->where($row)->update(['status' => $response->getStatusCode(), 'response' => Crypt::encryptString((string) $response->getContent())])
            : DB::table('idempotency_keys')->where($row)->delete();

        return $response;
    }
}
