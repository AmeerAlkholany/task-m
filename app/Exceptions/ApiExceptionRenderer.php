<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Turns exceptions on API routes into the standard error envelope.
 */
final class ApiExceptionRenderer
{
    public static function render(Throwable $e): ?JsonResponse
    {
        if ($e instanceof ApiException) {
            return ApiResponse::error($e->getMessage(), $e->errorCode, $e->statusCode, $e->errors);
        }

        if ($e instanceof ValidationException) {
            return ApiResponse::error(
                'The given data was invalid.',
                'VALIDATION_ERROR',
                422,
                $e->errors(),
            );
        }

        if ($e instanceof AuthenticationException) {
            return ApiResponse::error('Unauthenticated.', 'UNAUTHENTICATED', 401);
        }

        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return ApiResponse::error('Resource not found.', 'NOT_FOUND', 404);
        }

        if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
            return ApiResponse::error('This action is unauthorized.', 'FORBIDDEN', 403);
        }

        if ($e instanceof ThrottleRequestsException) {
            return ApiResponse::error('Too many attempts. Try again later.', 'TOO_MANY_REQUESTS', 429);
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $code = match ($status) {
                405 => 'METHOD_NOT_ALLOWED',
                default => 'HTTP_ERROR',
            };

            return ApiResponse::error(
                $e->getMessage() !== '' ? $e->getMessage() : 'Request failed.',
                $code,
                $status,
            );
        }

        $message = config('app.debug') ? $e->getMessage() : 'Server error.';

        return ApiResponse::error($message !== '' ? $message : 'Server error.', 'SERVER_ERROR', 500);
    }
}
