<?php

/**
 * Records an application event in activity_log. Never throws.
 */
function log_activity(
    PDO $pdo,
    ?int $actorId,
    string $role,
    string $action,
    ?string $targetType = null,
    ?int $targetId = null,
    ?string $details = null
): void {
    try {
        $roleClean = strtolower(trim($role));
        if ($roleClean === 'admin') {
            $actorRole = 'admin';
        } elseif ($roleClean === 'user' || $roleClean === 'student') {
            $actorRole = 'user';
        } else {
            $actorRole = 'guest';
        }

        $actionClean = trim($action);
        if ($actionClean === '') {
            return;
        }
        $actionClean = function_exists('mb_substr')
            ? mb_substr($actionClean, 0, 50, 'UTF-8')
            : substr($actionClean, 0, 50);

        $targetTypeClean = null;
        if ($targetType !== null) {
            $trimmed = trim($targetType);
            if ($trimmed !== '') {
                $targetTypeClean = function_exists('mb_substr')
                    ? mb_substr($trimmed, 0, 30, 'UTF-8')
                    : substr($trimmed, 0, 30);
            }
        }

        $targetIdClean = ($targetId !== null && $targetId > 0) ? $targetId : null;
        $actorIdClean = ($actorId !== null && $actorId > 0) ? $actorId : null;

        $detailsClean = null;
        if ($details !== null) {
            $trimmed = trim($details);
            if ($trimmed !== '') {
                $detailsClean = function_exists('mb_substr')
                    ? mb_substr($trimmed, 0, 255, 'UTF-8')
                    : substr($trimmed, 0, 255);
            }
        }

        $ip = null;
        if (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) {
            $ipTrimmed = trim($_SERVER['REMOTE_ADDR']);
            if ($ipTrimmed !== '') {
                $ip = substr($ipTrimmed, 0, 45);
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO activity_log (actor_id, actor_role, action, target_type, target_id, details, ip)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $actorIdClean,
            $actorRole,
            $actionClean,
            $targetTypeClean,
            $targetIdClean,
            $detailsClean,
            $ip,
        ]);
    } catch (Throwable $e) {
        error_log('log_activity failed: ' . $e->getMessage());
    }
}
