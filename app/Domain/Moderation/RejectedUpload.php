<?php

namespace App\Domain\Moderation;

use RuntimeException;

/** A safe moderation reason suitable for logs and the staff queue. */
final class RejectedUpload extends RuntimeException {}
