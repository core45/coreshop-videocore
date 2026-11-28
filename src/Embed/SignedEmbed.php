<?php

declare(strict_types=1);

namespace Core45\VideoCore\Embed;

/**
 * The result of signing one embed: the three query parameters VideoCore reads.
 */
final readonly class SignedEmbed
{
    public function __construct(
        public int $expires,
        public string $signature,
        public bool $boundToAddress,
    ) {}

    /**
     * @return array{vc_exp: string, vc_sig: string, vc_ip?: string}
     */
    public function toQuery(): array
    {
        $query = [
            'vc_exp' => (string) $this->expires,
            'vc_sig' => $this->signature,
        ];

        if ($this->boundToAddress) {
            $query['vc_ip'] = '1';
        }

        return $query;
    }
}
