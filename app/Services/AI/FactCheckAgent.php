<?php

namespace App\Services\AI;

class FactCheckAgent extends BaseAgent
{
    /**
     * @param array $context {
     *   content: string,
     *   context: 'samaj_post'|'samaj_comment',
     * }
     * @return array {
     *   verdict: 'clear'|'caution'|'warning',
     *   summary: string,
     *   flags: array<{claim: string, concern: string}>,
     * }
     */
    public function run(array $context): mixed
    {
        $payload = json_encode([
            'content' => $context['content'],
            'context' => $context['context'] ?? 'samaj_post',
        ]);

        $result = $this->callJson(
            promptKey:    'samaj_fact_check',
            userMessages: [['role' => 'user', 'content' => $payload]],
            maxTokens:    300,
        );

        return $result ?: [
            'verdict'  => 'caution',
            'summary'  => 'AI parse error — could not check this post automatically.',
            'flags'    => [],
        ];
    }
}
