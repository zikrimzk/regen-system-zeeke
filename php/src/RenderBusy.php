<?php
declare(strict_types=1);

namespace ReGen;

/** Every render slot is occupied; the caller should retry shortly. Nothing has been charged. */
final class RenderBusy extends \RuntimeException {}
