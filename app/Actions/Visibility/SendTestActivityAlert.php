<?php

namespace App\Actions\Visibility;

use App\Support\Apprise\AppriseApiClient;
use App\Support\MessagePrefix;
use Throwable;

/**
 * Sends a test message to an activity alert rule's Apprise target, which staff may not have saved yet.
 * The target carries credentials, so neither the result nor the log ever repeats it.
 */
class SendTestActivityAlert
{
    public function __construct(private readonly AppriseApiClient $client) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function __invoke(string $target): array
    {
        try {
            $delivered = $this->client->notify(
                url: $target,
                body: 'This is a test message from a WxNotify activity alert rule. No account activity happened.',
                title: MessagePrefix::apply('WxNotify Activity Alert (test)'),
            );
        } catch (Throwable $exception) {
            logger()->warning('Activity alert test message could not be sent', ['exception' => $exception::class]);

            return ['ok' => false, 'message' => 'WxNotify could not reach the Apprise server.'];
        }

        return $delivered
            ? ['ok' => true, 'message' => 'Apprise accepted the message. Check that it arrived.']
            : ['ok' => false, 'message' => 'Apprise did not deliver the message. Check the Apprise target.'];
    }
}
