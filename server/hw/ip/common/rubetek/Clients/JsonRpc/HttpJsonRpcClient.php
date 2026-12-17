<?php

namespace hw\ip\common\rubetek\Clients\JsonRpc;

use hw\ip\common\rubetek\Clients\Transport\Http;
use RuntimeException;

final class HttpJsonRpcClient implements JsonRpcClientInterface
{
    private int $requestId = 0;

    public function __construct(
        private readonly Http   $transport,
        private readonly string $path,
    )
    {
    }

    public function call(string $method, array|object|null $params = null): mixed
    {
        $id = ++$this->requestId;
        $request = JsonRpcProtocol::encodeRequest($method, $params, $id);
        $response = $this->transport->post($this->path, $request, ['Content-Type: application/json']);
        $decoded = JsonRpcProtocol::decodeResponse($response, $method);

        if (($decoded['id'] ?? null) !== $id) {
            throw new RuntimeException("Unexpected JSON-RPC response ID for method $method");
        }

        return JsonRpcProtocol::getResult($decoded, $method);
    }
}
