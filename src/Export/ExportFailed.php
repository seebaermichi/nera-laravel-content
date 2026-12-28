<?php

namespace NeraStatic\LaravelContent\Export;

use RuntimeException;

/**
 * The export could not run or could not write: nothing of it may stay.
 *
 * @internal
 */
final class ExportFailed extends RuntimeException {}
