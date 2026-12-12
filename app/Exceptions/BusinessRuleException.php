<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * استثناء يُرمى عند مخالفة قاعدة عمل؛ رسالته آمنة للعرض للمستخدم.
 */
class BusinessRuleException extends RuntimeException
{
}
