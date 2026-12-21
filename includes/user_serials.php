<?php
/**
 * Continuous user numbers for the admin panel.
 *
 * users.id has gaps (deleted and test accounts) but is the permanent key that
 * every payment, share and referral points to, so it never changes. The admin
 * screens show this number instead: 1, 2, 3 ... in sign-up order over active
 * accounts, worked out on the fly. Deleting a user closes the gap, so later
 * numbers move down by one. Never store it or look a user up by it.
 */
function userSerialJoin(string $userIdColumn = 'u.id', string $alias = 'sn'): string
{
    return " LEFT JOIN (
                SELECT id AS serial_user_id, ROW_NUMBER() OVER (ORDER BY id) AS serial_no
                  FROM users WHERE is_deleted = 0
             ) $alias ON $alias.serial_user_id = $userIdColumn ";
}
