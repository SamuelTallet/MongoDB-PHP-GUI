<?php

namespace MPG;

use Nimbly\Capsule\Response;

class FileResponse extends Response {

    public function __construct(int $statusCode, string $body, array $headers = []) {

        return parent::__construct($statusCode, $body, $headers);

    }

}
