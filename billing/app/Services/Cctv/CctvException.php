<?php

namespace App\Services\Cctv;

/** Error ramah dari CctvClient (mesin mati, ditolak, timeout). Code = HTTP status bila ada. */
class CctvException extends \RuntimeException
{
}
