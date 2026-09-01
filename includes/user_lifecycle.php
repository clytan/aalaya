<?php
/**
 * User lifecycle — soft delete.
 *
 * Deleting a user must NEVER remove rows. Every invoice, point movement, share
 * allocation, referral transaction and investment stays keyed to the original
 * user_id so the financial history remains intact and auditable.
 *
 * A deleted user must also be able to register again from scratch. Two columns
 * stand in the way, because both carry a UNIQUE index:
 *
 *     users.email          UNIQUE, nullable
 *     users.digilocker_id  UNIQUE, nullable
 *
 * A soft-deleted row still holds those values, so a fresh signup with the same
 * address would hit a duplicate-key error no matter what the application-level
 * checks say. They are therefore "released" with a reversible prefix
 * (del<id>_original) rather than being wiped — the original value stays
 * readable in the row, and the constraint is freed.
 *
 * users.phone carries no unique index, so it needs no mangling; the duplicate
 * checks in the registration endpoints simply ignore deleted rows.
 *
 * users.referral_code is deliberately NOT released. Codes are per-user and
 * must never be handed to somebody else.
 */

if (!function_exists('softDeleteUser')) {
    /**
     * Soft-deletes a user and frees their unique identifiers for reuse.
     *
     * Safe to call inside an open transaction — it opens none of its own.
     *
     * @return array{deleted:bool,released_email:?string,released_digilocker:?string}
     */
    function softDeleteUser($pdo, $userId)
    {
        $stmt = $pdo->prepare("SELECT id, email, digilocker_id, is_deleted FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return ['deleted' => false, 'released_email' => null, 'released_digilocker' => null];
        }

        // Already deleted — don't double-prefix the identifiers.
        if ((int) $user['is_deleted'] === 1) {
            return ['deleted' => true, 'released_email' => null, 'released_digilocker' => null];
        }

        $prefix = 'del' . (int) $user['id'] . '_';

        // Only prefix when there is a value to free, and keep inside the column
        // width (email varchar(100), digilocker_id varchar(255)).
        $newEmail = $user['email'];
        if ($newEmail !== null && $newEmail !== '') {
            $newEmail = substr($prefix . $newEmail, 0, 100);
        }

        $newDigilocker = $user['digilocker_id'];
        if ($newDigilocker !== null && $newDigilocker !== '') {
            $newDigilocker = substr($prefix . $newDigilocker, 0, 255);
        }

        $pdo->prepare(
            "UPDATE users
                SET is_deleted = 1,
                    is_banned = 1,
                    email = ?,
                    digilocker_id = ?
              WHERE id = ?"
        )->execute([$newEmail, $newDigilocker, $userId]);

        return [
            'deleted'             => true,
            'released_email'      => $user['email'],
            'released_digilocker' => $user['digilocker_id'],
        ];
    }
}
