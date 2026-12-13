<?php

declare(strict_types=1);

namespace App\Libraries;

/** รายการใน batch ผิดแบบถาวร (ส่งใหม่ก็ไม่หาย) => ปฏิเสธรายการนี้แต่ยังตอบ 2xx ให้ gateway ลบออกจากคิว */
final class InvalidGatewayItem extends \RuntimeException
{
}
