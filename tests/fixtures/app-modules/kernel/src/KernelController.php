<?php

declare(strict_types=1);

namespace Myapp\Kernel;

final class KernelController
{
    public function __invoke(): string
    {
        return 'kernel';
    }
}
