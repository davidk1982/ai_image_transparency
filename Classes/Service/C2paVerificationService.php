<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Service;

use DavidKohr\AiImageTransparency\Constants;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Optional cryptographic C2PA verification via the official c2patool binary.
 *
 * When the binary is not installed/configured, {@see isAvailable()} is false and
 * callers fall back to presence-only detection — the extension stays usable
 * standalone. Verification is deliberately *not* implemented in pure PHP (no
 * mature library exists); the binary is invoked via proc_open with an argument
 * array (no shell → no injection) and a timeout.
 *
 * Grounded against real c2patool 0.9.12 output (see Tests/Fixtures).
 */
final class C2paVerificationService implements C2paVerifierInterface
{
    /**
     * Suffixes of c2patool validation_status codes that denote success.
     */
    private const SUCCESS_CODE_SUFFIXES = ['.validated', '.match', '.trusted', '.accessible'];

    private const CODE_SIGNATURE_VALID = 'claimSignature.validated';
    private const CODE_TRUSTED = 'signingCredential.trusted';

    /**
     * Failure codes that concern only the image data or the signing certificate,
     * not the signed claim (prefix match).
     */
    private const CLAIM_INTACT_FAILURE_PREFIXES = [
        'assertion.dataHash.',
        'assertion.boxesHash.',
        'assertion.bmffHash.',
        'signingCredential.untrusted',
        'timeStamp.',
    ];

    // Current-format validation_state values (c2patool >= 0.2x).
    private const STATE_VALID = 'Valid';
    private const STATE_TRUSTED = 'Trusted';

    private const TIMEOUT_SECONDS = 20;

    /**
     * Ingredient relationships of an image the asset was made from.
     */
    private const INPUT_IMAGE_RELATIONSHIPS = ['inputTo', 'parentOf'];

    private const DST_TRAINED_ALGORITHMIC_MEDIA = 'trainedalgorithmicmedia';

    private const INGREDIENT_CHAIN_MAX_DEPTH = 10;

    /**
     * @var string Binary name (resolved via PATH) or absolute path
     */
    private readonly string $binaryPath;

    /**
     * @var string Path to a PEM trust-anchor list (empty = no trust check)
     */
    private readonly string $trustAnchorsPath;

    /**
     * @var bool|null Cached availability probe
     */
    private ?bool $available = null;

    public function __construct(?string $binaryPath = null, ?string $trustAnchorsPath = null)
    {
        if ($binaryPath === null || $trustAnchorsPath === null) {
            $config = $this->loadConfig();
            $binaryPath = $binaryPath ?? $config['binaryPath'];
            $trustAnchorsPath = $trustAnchorsPath ?? $config['trustAnchors'];
        }
        $this->binaryPath = trim((string)$binaryPath);
        $this->trustAnchorsPath = trim((string)$trustAnchorsPath);
    }

    /**
     * Whether the c2patool binary can be executed.
     */
    public function isAvailable(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }
        if ($this->binaryPath === '') {
            return $this->available = false;
        }
        [$exit] = $this->run([$this->binaryPath, '--version'], null, 5);

        return $this->available = ($exit === 0);
    }

    /**
     * Verify a local file. Returns null when verification could not be performed
     * (binary unavailable, unreadable file); a result with signatureValid=false
     * when a manifest is present but invalid.
     */
    public function verify(string $absolutePath): ?C2paVerificationResult
    {
        if ($absolutePath === '' || !is_readable($absolutePath) || !$this->isAvailable()) {
            return null;
        }

        $args = [$this->binaryPath, $absolutePath, '--detailed'];
        $trustRequired = $this->trustAnchorsPath !== '' && is_readable($this->trustAnchorsPath);
        if ($trustRequired) {
            array_push($args, 'trust', '--trust_anchors', $this->trustAnchorsPath);
        }

        [, $stdout] = $this->run($args, null, self::TIMEOUT_SECONDS);

        $result = $this->parseManifestJson($stdout);

        return $trustRequired ? $result->withTrustRequired() : $result;
    }

    /**
     * Parse c2patool's `--detailed` JSON into a result. Pure (no process), so it
     * can be unit-tested against captured fixtures. An empty/undecodable payload
     * means the manifest is present but could not be validated → invalid.
     */
    public function parseManifestJson(string $stdout): C2paVerificationResult
    {
        $stdout = trim($stdout);
        if ($stdout === '') {
            return C2paVerificationResult::invalid();
        }
        $json = json_decode($stdout, true);
        if (!is_array($json) || !isset($json['manifests']) || !is_array($json['manifests'])) {
            return C2paVerificationResult::invalid();
        }

        $manifest = $this->activeManifest($json);

        if (isset($json['validation_state'])) {
            // Current format (c2patool >= 0.2x): a summarised state plus grouped results.
            $state = (string)$json['validation_state'];
            $signatureValid = in_array($state, [self::STATE_VALID, self::STATE_TRUSTED], true);
            $trustValidated = ($state === self::STATE_TRUSTED);
            $codes = $this->collectResultCodes((array)($json['validation_results'] ?? []));
            $failureCodes = $this->collectResultCodes((array)($json['validation_results'] ?? []), ['failure']);
        } else {
            // Legacy format (c2patool 0.9.x): a flat validation_status array of codes.
            $codes = [];
            foreach ((array)($json['validation_status'] ?? []) as $entry) {
                if (is_array($entry) && isset($entry['code'])) {
                    $codes[] = (string)$entry['code'];
                }
            }
            $signatureValid = in_array(self::CODE_SIGNATURE_VALID, $codes, true) && !$this->hasFailure($codes);
            $trustValidated = in_array(self::CODE_TRUSTED, $codes, true);
            $failureCodes = array_values(array_filter($codes, fn(string $code): bool => $this->hasFailure([$code])));
        }
        $claimIntact = $signatureValid || $this->isClaimIntact($codes, $failureCodes);

        // signature_info (default output) or signature (detailed output)
        $sig = (array)($manifest['signature'] ?? $manifest['signature_info'] ?? []);
        $issuer = isset($sig['issuer']) && $sig['issuer'] !== '' ? (string)$sig['issuer'] : null;
        $signedAt = null;
        if (isset($sig['time']) && $sig['time'] !== '') {
            $ts = strtotime((string)$sig['time']);
            $signedAt = $ts !== false ? $ts : null;
        }

        $claimGenerator = null;
        if (isset($manifest['claim']['claim_generator'])) {
            $claimGenerator = (string)$manifest['claim']['claim_generator'];
        } elseif (isset($manifest['claim_generator'])) {
            $claimGenerator = (string)$manifest['claim_generator'];
        } else {
            $claimGenerator = $this->claimGeneratorInfoName(
                $manifest['claim']['claim_generator_info'] ?? $manifest['claim_generator_info'] ?? null
            );
        }

        [$editActions, $digitalSourceTypes, $softwareAgents] = $this->extractActions($manifest);
        $basedOnInputImage = $this->isBasedOnInputImage((array)$json['manifests'], $manifest, 0);

        return new C2paVerificationResult(
            $signatureValid,
            $trustValidated,
            $issuer,
            $signedAt,
            $claimGenerator !== '' ? $claimGenerator : null,
            $editActions,
            $digitalSourceTypes,
            $codes,
            $softwareAgents,
            $claimIntact,
            $basedOnInputImage
        );
    }

    /**
     * @param mixed $info claim_generator_info: a single entry or a list of entries
     */
    private function claimGeneratorInfoName(mixed $info): ?string
    {
        if (!is_array($info)) {
            return null;
        }
        $entry = array_is_list($info) ? ($info[0] ?? null) : $info;
        if (!is_array($entry) || !isset($entry['name']) || !is_string($entry['name']) || $entry['name'] === '') {
            return null;
        }

        return $entry['name'];
    }

    /**
     * @param array<string, mixed> $json
     * @return array<string, mixed>
     */
    private function activeManifest(array $json): array
    {
        $manifests = (array)$json['manifests'];
        $active = (string)($json['active_manifest'] ?? '');
        if ($active !== '' && isset($manifests[$active]) && is_array($manifests[$active])) {
            return $manifests[$active];
        }
        $first = reset($manifests);

        return is_array($first) ? $first : [];
    }

    /**
     * @param array<string, mixed> $manifest
     * @return array{0: array<int, string>, 1: array<int, string>, 2: array<int, string>}
     */
    private function extractActions(array $manifest): array
    {
        $actions = [];
        foreach ((array)($manifest['assertion_store'] ?? []) as $label => $assertion) {
            if ($this->isActionsLabel((string)$label) && is_array($assertion)) {
                array_push($actions, ...array_values((array)($assertion['actions'] ?? [])));
            }
        }
        foreach ((array)($manifest['assertions'] ?? []) as $assertion) {
            if (is_array($assertion) && $this->isActionsLabel((string)($assertion['label'] ?? ''))) {
                array_push($actions, ...array_values((array)($assertion['data']['actions'] ?? [])));
            }
        }

        $editActions = [];
        $digitalSourceTypes = [];
        $softwareAgents = [];
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            if (isset($action['action'])) {
                $editActions[] = (string)$action['action'];
            }
            $dst = $action['parameters']['digitalSourceType'] ?? ($action['digitalSourceType'] ?? null);
            if (is_string($dst) && $dst !== '') {
                $digitalSourceTypes[] = $dst;
            }
            $agent = $action['softwareAgent'] ?? null;
            if (is_array($agent)) {
                $agent = $agent['name'] ?? null;
            }
            if (is_string($agent) && $agent !== '') {
                $softwareAgents[] = $agent;
            }
        }

        return [
            $editActions,
            array_values(array_unique($digitalSourceTypes)),
            array_values(array_unique($softwareAgents)),
        ];
    }

    /**
     * Whether the manifest was made from an input image that is not itself purely AI-generated:
     * an ingredient with the relationship inputTo or parentOf without a manifest of its own, or
     * whose manifest is not a pure AI generation.
     *
     * @param array<string, mixed> $manifests
     * @param array<string, mixed> $manifest
     */
    private function isBasedOnInputImage(array $manifests, array $manifest, int $depth): bool
    {
        if ($depth > self::INGREDIENT_CHAIN_MAX_DEPTH) {
            return false;
        }
        foreach ($this->extractIngredients($manifest) as $ingredient) {
            if (!in_array((string)($ingredient['relationship'] ?? ''), self::INPUT_IMAGE_RELATIONSHIPS, true)) {
                continue;
            }
            $label = $this->ingredientManifestLabel($ingredient);
            $ingredientManifest = $label !== '' && is_array($manifests[$label] ?? null) ? $manifests[$label] : null;
            if ($ingredientManifest === null || !$this->isAiGenerated($ingredientManifest)) {
                return true;
            }
            if ($this->isBasedOnInputImage($manifests, $ingredientManifest, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function isAiGenerated(array $manifest): bool
    {
        foreach ($this->extractActions($manifest)[1] as $digitalSourceType) {
            if (strtolower(basename($digitalSourceType)) === self::DST_TRAINED_ALGORITHMIC_MEDIA) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ingredient assertions in the detailed format (assertion_store) and the default format (ingredients).
     *
     * @param array<string, mixed> $manifest
     * @return array<int, array<string, mixed>>
     */
    private function extractIngredients(array $manifest): array
    {
        $ingredients = [];
        foreach ((array)($manifest['assertion_store'] ?? []) as $label => $assertion) {
            if (preg_match('/^c2pa\.ingredient(\.v\d+)?(__\d+)?$/', (string)$label) === 1 && is_array($assertion)) {
                $ingredients[] = $assertion;
            }
        }
        foreach ((array)($manifest['ingredients'] ?? []) as $ingredient) {
            if (is_array($ingredient)) {
                $ingredients[] = $ingredient;
            }
        }

        return $ingredients;
    }

    /**
     * @param array<string, mixed> $ingredient
     */
    private function ingredientManifestLabel(array $ingredient): string
    {
        if (is_string($ingredient['active_manifest'] ?? null)) {
            return $ingredient['active_manifest'];
        }
        $url = $ingredient['activeManifest']['url'] ?? ($ingredient['c2pa_manifest']['url'] ?? '');
        if (is_string($url) && preg_match('#/c2pa/([^/]+)#', $url, $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    private function isActionsLabel(string $label): bool
    {
        return preg_match('/^c2pa\.actions(\.v2)?(__\d+)?$/', $label) === 1;
    }

    /**
     * Collect all `code` values from the current-format validation_results
     * (each section has success/informational/failure arrays).
     *
     * @param array<string, mixed> $validationResults
     * @param array<int, string> $buckets
     * @return array<int, string>
     */
    private function collectResultCodes(array $validationResults, array $buckets = ['success', 'informational', 'failure']): array
    {
        $codes = [];
        foreach ($validationResults as $section) {
            if (!is_array($section)) {
                continue;
            }
            foreach ($buckets as $bucket) {
                foreach ((array)($section[$bucket] ?? []) as $entry) {
                    if (is_array($entry) && isset($entry['code'])) {
                        $codes[] = (string)$entry['code'];
                    }
                }
            }
        }

        return $codes;
    }

    /**
     * Whether the claim signature validated and every failure concerns only the image data,
     * the signing certificate or the timestamp.
     *
     * @param array<int, string> $codes
     * @param array<int, string> $failureCodes
     */
    private function isClaimIntact(array $codes, array $failureCodes): bool
    {
        if (!in_array(self::CODE_SIGNATURE_VALID, $codes, true)) {
            return false;
        }
        foreach ($failureCodes as $code) {
            $allowed = false;
            foreach (self::CLAIM_INTACT_FAILURE_PREFIXES as $prefix) {
                if (str_starts_with($code, $prefix)) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, string> $codes
     */
    private function hasFailure(array $codes): bool
    {
        foreach ($codes as $code) {
            $isSuccess = false;
            foreach (self::SUCCESS_CODE_SUFFIXES as $suffix) {
                if (substr($code, -strlen($suffix)) === $suffix) {
                    $isSuccess = true;
                    break;
                }
            }
            if (!$isSuccess) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run a command via proc_open with an argument array (no shell).
     *
     * @param list<string> $args
     * @param array<string, string>|null $extraEnv
     * @return array{0: int, 1: string, 2: string} [exitCode, stdout, stderr]
     */
    private function run(array $args, ?array $extraEnv, int $timeout): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = null;
        if ($extraEnv !== null) {
            $env = array_merge(getenv(), $extraEnv);
        }

        $process = @proc_open($args, $descriptors, $pipes, null, $env);
        if (!is_resource($process)) {
            return [127, '', 'unable to start process'];
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $exitCode = 0;
        $deadline = microtime(true) + $timeout;

        while (true) {
            $stdout .= (string)stream_get_contents($pipes[1]);
            $stderr .= (string)stream_get_contents($pipes[2]);

            $status = proc_get_status($process);
            if (!$status['running']) {
                $exitCode = (int)$status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process, 9);
                $exitCode = 124;
                break;
            }
            usleep(20000);
        }

        $stdout .= (string)stream_get_contents($pipes[1]);
        $stderr .= (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return [$exitCode, $stdout, $stderr];
    }

    /**
     * @return array{binaryPath: string, trustAnchors: string}
     */
    private function loadConfig(): array
    {
        $raw = [];
        try {
            $raw = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get(Constants::EXT_KEY) ?: [];
        } catch (\Throwable $e) {
            $raw = [];
        }

        $binary = trim((string)($raw['c2patoolPath'] ?? ''));
        if ($binary === '') {
            $binary = '/usr/local/bin/c2patool';
        }

        return [
            'binaryPath' => $binary,
            'trustAnchors' => (string)($raw['c2paTrustAnchors'] ?? ''),
        ];
    }
}
