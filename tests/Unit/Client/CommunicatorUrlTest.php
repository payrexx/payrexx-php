<?php

use Payrexx\CommunicationAdapter\AbstractCommunication;
use Payrexx\Models\Base;
use Payrexx\Models\Request\EcrPairing;
use Payrexx\Models\Request\EcrPayment;
use Payrexx\Models\Request\Gateway;
use Payrexx\Models\Request\PaymentMethod;
use Payrexx\Models\Request\Payout;
use Payrexx\Models\Request\Transaction;
use Payrexx\Payrexx;
use Payrexx\PayrexxException;

class UrlCapturingCommunication extends AbstractCommunication
{
    public static string $url = '';

    public function requestApi(string $apiUrl, array $params = [], string $method = 'POST', array $httpHeader = []): array
    {
        self::$url = $apiUrl;

        return ['info' => ['http_code' => 200], 'body' => ['data' => [[]]]];
    }
}

function captureUrlPath(string $method, Base $model): string
{
    (new Payrexx('demo', 'demo', UrlCapturingCommunication::class))->$method($model);

    return substr(UrlCapturingCommunication::$url, strlen('https://api.payrexx.com/v'));
}

function modelWithId(string $class, int|string $id): Base
{
    $model = new $class();
    $model->setId($id);

    return $model;
}

it('keeps the URL for regular IDs', function (string $class, int|string $id, string $expected) {
    expect(captureUrlPath('getOne', modelWithId($class, $id)))->toEndWith($expected);
})->with([
    'integer' => [Gateway::class, 123, '/Gateway/123/'],
    'numeric string' => [Gateway::class, '123', '/Gateway/123/'],
    'zero' => [Gateway::class, 0, '/Gateway/0/'],
    'name' => [PaymentMethod::class, 'post-finance_pay', '/PaymentMethod/post-finance_pay/'],
    'all characters allowed in a path segment' => [Gateway::class, "aZ09-._~!$&'()*+,;=:@", "/Gateway/aZ09-._~!$&'()*+,;=:@/"],
]);

it('keeps the URL for a transaction ID with prefix', function (string $id) {
    expect(captureUrlPath('getOne', modelWithId(Transaction::class, $id)))->toEndWith('/Transaction/' . $id . '/')
        ->and(captureUrlPath('refund', modelWithId(Transaction::class, $id)))->toEndWith('/Transaction/' . $id . '/refund');
})->with([
    'uuid' => 'uuid:0f8fad5b-d9cb-469f-a165-70867728950e',
    'id' => 'id:123',
]);

it('keeps the URL for a UUID and for a request without ID', function () {
    $payout = new Payout();
    $payout->setUuid('0f8fad5b-d9cb-469f-a165-70867728950e');

    expect(captureUrlPath('details', $payout))->toEndWith('/Payout/0f8fad5b-d9cb-469f-a165-70867728950e/details')
        ->and(captureUrlPath('create', new Gateway()))->toEndWith('/Gateway/0/');
});

it('sends an ID as one path segment', function (string $id, string $expected) {
    $payout = new Payout();
    $payout->setUuid($id);

    expect(captureUrlPath('getOne', modelWithId(Gateway::class, $id)))->toEndWith('/Gateway/' . $expected . '/')
        ->and(captureUrlPath('getOne', $payout))->toEndWith('/Payout/' . $expected . '/');
})->with([
    'reserved characters' => ['a/b?c=d&e#f', 'a%2Fb%3Fc=d&e%23f'],
    'space and umlaut' => ['ä b', '%C3%A4%20b'],
    'percent sign' => ['50%', '50%25'],
    'already encoded' => ['a%2Fb%20c', 'a%2Fb%20c'],
]);

it('keeps the two path segments of an ECR payment ID', function (int|string $paymentId, string $expected) {
    $payment = new EcrPayment('S1F2-0001');
    $payment->setPaymentId($paymentId);

    expect(captureUrlPath('getEcrPayment', $payment))->toEndWith('/ecr/S1F2-0001/payment/' . $expected . '/')
        ->and(captureUrlPath('voidEcrPayment', $payment))->toEndWith('/ecr/S1F2-0001/payment/' . $expected . '/void');
})->with([
    'integer' => [42, '42'],
    'string' => ['abc-42', 'abc-42'],
    'reserved characters' => ['4/2?x', '4%2F2%3Fx'],
]);

it('sends an ECR serial number as one path segment', function (string $serialNumber, string $expected) {
    $pairing = new EcrPairing();
    $pairing->setSerialNumber($serialNumber);

    expect(captureUrlPath('getEcrPaymentMethods', $pairing))->toEndWith('/ecr/' . $expected . '//0/paymentMethods')
        ->and(captureUrlPath('payment', new EcrPayment($serialNumber, 100, 'CHF')))->toEndWith('/ecr/' . $expected . '/0/payment');
})->with([
    'regular' => ['S1F2-0001', 'S1F2-0001'],
    'reserved characters' => ['S1/F2?x', 'S1%2FF2%3Fx'],
]);

it('rejects a dot segment before sending the request', function (Base $model) {
    UrlCapturingCommunication::$url = '';

    expect(fn () => captureUrlPath('getOne', $model))->toThrow(PayrexxException::class, 'Invalid ID or serial number')
        ->and(UrlCapturingCommunication::$url)->toBe('');
})->with(function () {
    foreach (['.', '..', '%2E', '.%2e'] as $value) {
        $payout = new Payout();
        $payout->setUuid($value);
        $ecrPayment = new EcrPayment('S1F2-0001');
        $ecrPayment->setPaymentId($value);
        $ecrPairing = new EcrPairing();
        $ecrPairing->setSerialNumber($value);

        yield "ID $value" => [modelWithId(Gateway::class, $value)];
        yield "UUID $value" => [$payout];
        yield "ECR payment ID $value" => [$ecrPayment];
        yield "ECR payment serial number $value" => [new EcrPayment($value)];
        yield "ECR pairing serial number $value" => [$ecrPairing];
    }
});

it('keeps the URL for an ID that only contains dots among other characters', function (string $id) {
    expect(captureUrlPath('getOne', modelWithId(Gateway::class, $id)))->toEndWith('/Gateway/' . $id . '/');
})->with(['1.0', '.a', '...']);
