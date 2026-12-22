<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\InvalidCrashSharingException;
use App\Model\Service\CrashSharingService;
use Cake\Http\Response;

/**
 * Handles crash sharing settings and include-rule routes.
 *
 * The controller translates browser requests. Rule eligibility and copy
 * updates stay in the sharing model service.
 */
class CrashSharingController extends AppController
{
    /**
     * Read the current member's sharing settings.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function view(string $crashId): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }

        try {
            $crash = $this->fetchTable('Crashes')->get($validId);
            if (!$this->Authorization->can($crash, 'view')) {
                throw new CrashNotVisibleException(
                    'The crash does not exist or is not visible to this account.',
                );
            }
            $data = (new CrashSharingService())->settings($account, $validId);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, ['data' => $data]);
    }

    /**
     * Replace the current member's sharing settings.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function update(string $crashId): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }
        $values = $this->settingValues($this->request->getData());
        if ($values instanceof Response) {
            return $values;
        }

        try {
            $crash = $this->fetchTable('Crashes')->get($validId);
            if (!$this->Authorization->can($crash, 'view')) {
                throw new CrashNotVisibleException(
                    'The crash does not exist or is not visible to this account.',
                );
            }
            $data = (new CrashSharingService())->replaceSettings(
                $account,
                $validId,
                $values['share_everything'],
                $values['attribution_override'],
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, ['data' => $data]);
    }

    /**
     * List the current member's include rules.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function ruleIndex(string $crashId): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }

        try {
            $data = (new CrashSharingService())->rules($account, $validId);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, [
            'data' => $data,
            'meta' => ['next_cursor' => null],
        ]);
    }

    /**
     * Add an include rule for the current member.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function ruleAdd(string $crashId): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }
        $values = $this->ruleValues($this->request->getData());
        if ($values instanceof Response) {
            return $values;
        }

        try {
            $data = (new CrashSharingService())
                ->addRule($account, $validId, $values);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (InvalidCrashSharingException $exception) {
            return $this->validationProblem([[
                'field' => 'target',
                'code' => 'invalid',
                'message' => $exception->getMessage(),
            ]]);
        }

        return $this->jsonResponse(201, ['data' => $data]);
    }

    /**
     * Remove the current member's include rule.
     *
     * @param string $crashId Crash ID.
     * @param string $ruleId Rule ID.
     * @return \Cake\Http\Response
     */
    public function ruleDelete(string $crashId, string $ruleId): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validCrashId = $this->routeId($crashId, 'crash_id');
        if ($validCrashId instanceof Response) {
            return $validCrashId;
        }
        $validRuleId = $this->routeId($ruleId, 'rule_id');
        if ($validRuleId instanceof Response) {
            return $validRuleId;
        }

        try {
            (new CrashSharingService())
                ->deleteRule($account, $validCrashId, $validRuleId);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        }

        return $this->response
            ->withStatus(204)
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @return \Cake\Http\Response|int
     */
    private function routeId(string $value, string $field): int|Response
    {
        if (preg_match('/\A[1-9][0-9]*\z/', $value) !== 1) {
            return $this->validationProblem([[
                'field' => $field,
                'code' => 'invalid',
                'message' => "The {$field} field shall be a positive integer.",
            ]]);
        }

        return (int)$value;
    }

    /**
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array{
     *   share_everything: bool,
     *   attribution_override: bool|null
     * }
     */
    private function settingValues(mixed $data): array|Response
    {
        if (
            !is_array($data)
            || array_is_list($data)
            || array_keys($data) !== ['share_everything', 'attribution_override']
            || !is_bool($data['share_everything'] ?? null)
            || (
                $data['attribution_override'] !== null
                && !is_bool($data['attribution_override'])
            )
        ) {
            return $this->validationProblem([[
                'field' => 'sharing',
                'code' => 'invalid',
                'message' => 'The request shall contain sharing settings.',
            ]]);
        }

        return [
            'share_everything' => $data['share_everything'],
            'attribution_override' => $data['attribution_override'],
        ];
    }

    /**
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array<string, int|string>
     */
    private function ruleValues(mixed $data): array|Response
    {
        if (!is_array($data) || array_is_list($data)) {
            return $this->ruleProblem();
        }
        $type = $data['target_type'] ?? null;
        $expected = match ($type) {
            'system' => (
                array_key_exists('system_address', $data)
                    ? ['target_type', 'system_address']
                    : ['target_type', 'system_name']
            ),
            'body' => ['target_type', 'body_record_id'],
            'location' => ['target_type', 'body_record_id', 'location_key'],
            'source' => ['target_type', 'source_deposit_id'],
            default => [],
        };
        if (
            $expected === [] || array_diff(
                array_merge(array_keys($data), $expected),
                array_intersect(array_keys($data), $expected),
            ) !== []
        ) {
            return $this->ruleProblem();
        }
        foreach ($data as $field => $value) {
            if ($field === 'target_type') {
                continue;
            }
            if (
                $field === 'system_name'
                && is_string($value)
                && trim($value) !== ''
                && mb_strlen($value) <= 255
            ) {
                continue;
            }
            if (
                $field !== 'system_name'
                && is_int($value)
                && $value >= ($field === 'location_key' ? 1 : 0)
            ) {
                continue;
            }

            return $this->ruleProblem();
        }

        return $data;
    }

    /**
     * @return \Cake\Http\Response
     */
    private function ruleProblem(): Response
    {
        return $this->validationProblem([[
            'field' => 'target',
            'code' => 'invalid',
            'message' => 'The request shall contain one valid include target.',
        ]]);
    }

    /**
     * @return \Cake\Http\Response
     */
    private function authenticationProblem(): Response
    {
        return $this->problemResponse(
            401,
            'https://crashcollective.invalid/problems/authentication-required',
            'Authentication required',
            'The browser API requires an authenticated account.',
        );
    }

    /**
     * @param list<array{field: string, code: string, message: string}> $errors Validation errors.
     * @return \Cake\Http\Response
     */
    private function validationProblem(array $errors): Response
    {
        return $this->problemResponse(
            422,
            'https://crashcollective.invalid/problems/validation',
            'Validation failed',
            'The request contains invalid values.',
            $errors,
        );
    }

    /**
     * @param string $detail Problem detail.
     * @return \Cake\Http\Response
     */
    private function notFoundProblem(string $detail): Response
    {
        return $this->problemResponse(
            404,
            'https://crashcollective.invalid/problems/not-found',
            'Resource not found',
            $detail,
        );
    }
}
