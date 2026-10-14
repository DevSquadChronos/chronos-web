<?php

declare(strict_types = 1);

use Laravel\Telescope\Telescope;

test('telescope hides git remote urls so reported credentials are never recorded', function () {
    expect(Telescope::$hiddenRequestParameters)->toContain('url', 'previous_url');
});
