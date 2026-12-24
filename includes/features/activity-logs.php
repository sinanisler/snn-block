<?php
/**
 * What is written into the activity log: one hook for each thing that happens. How entries are kept, read and shown is in
 * logs/activity.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/logs/activity.php';

// User login
add_action( 'wp_login', function( $user_login, $user ) {
    snn_log_user_activity( 'User Logged In', $user_login, $user->ID, 'user_login' );
}, 10, 2 );

// User logout
add_action( 'wp_logout', function( $user_id ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        snn_log_user_activity( 'User Logged Out', $user->user_login, $user_id, 'user_logout' );
    }
});

// User registration
add_action( 'user_register', function( $user_id ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        snn_log_user_activity( 'User Registered', $user->user_login, $user_id, 'user_register' );
    }
});

// User profile update - also track email and password changes
add_action( 'profile_update', function( $user_id, $old_user_data, $userdata = array() ) {
    $user = get_user_by( 'id', $user_id );
    if ( ! $user ) {
        return;
    }

    // Log general profile update
    snn_log_user_activity( 'User Profile Updated', $user->user_login, $user_id, 'user_profile_update' );

    // Check if email was changed
    if ( isset( $old_user_data->user_email ) && $old_user_data->user_email !== $user->user_email ) {
        snn_log_user_activity(
            "Email Changed from {$old_user_data->user_email} to {$user->user_email}",
            $user->user_login,
            $user_id,
            'email_changed'
        );
    }

    // Check if password was changed (userdata contains the new pass if changed)
    if ( is_array( $userdata ) && ! empty( $userdata['user_pass'] ) ) {
        snn_log_user_activity( 'Password Changed', $user->user_login, $user_id, 'password_changed' );
    }
}, 10, 3 );

// User deleted
add_action( 'deleted_user', function( $user_id, $reassign ) {
    snn_log_user_activity( 'User Deleted', 'User ID: ' . $user_id, $user_id, 'user_deleted' );
}, 10, 2 );

// User role change
add_action( 'set_user_role', function( $user_id, $role, $old_roles ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        $old_roles_str = is_array( $old_roles ) ? implode( ', ', $old_roles ) : 'none';
        snn_log_user_activity( "User Role Changed from {$old_roles_str} to {$role}", $user->user_login, $user_id, 'user_role_change' );
    }
}, 10, 3 );

// User capability change - Role added
add_action( 'add_user_role', function( $user_id, $role ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        snn_log_user_activity( "Role '{$role}' Added to User", $user->user_login, $user_id, 'user_capability_change' );
    }
}, 10, 2 );

// User capability change - Role removed
add_action( 'remove_user_role', function( $user_id, $role ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        snn_log_user_activity( "Role '{$role}' Removed from User", $user->user_login, $user_id, 'user_capability_change' );
    }
}, 10, 2 );

// Password reset
add_action( 'password_reset', function( $user, $new_pass ) {
    snn_log_user_activity( 'Password Reset', $user->user_login, $user->ID, 'password_reset' );
}, 10, 2 );

// Failed login attempts
add_action( 'wp_login_failed', function( $username ) {
    snn_log_user_activity( 'Failed Login Attempt', $username, 0, 'failed_login' );
});

// Session destroyed
add_action( 'destroy_user_session', function( $session_token ) {
    $user = wp_get_current_user();
    if ( $user && $user->ID ) {
        snn_log_user_activity( 'Session Destroyed', $user->user_login, $user->ID, 'session_destroyed' );
    }
});

// All sessions destroyed for a user
add_action( 'destroy_all_sessions_for_user', function( $user_id ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        snn_log_user_activity( 'All Sessions Destroyed', $user->user_login, $user_id, 'session_destroyed' );
    }
});

// Post/Page updated (including creation and status changes)
add_action( 'post_updated', function( $post_id, $post_after, $post_before ) {
    // Ignore revisions, our own log entries, and items being trashed (handled by wp_trash_post)
    if ( wp_is_post_revision( $post_id ) || $post_after->post_type === 'snn_activity_log' || $post_after->post_status === 'trash' ) {
        return;
    }

    $post_type = get_post_type_object( $post_after->post_type );
    $action_label = $post_type ? $post_type->labels->singular_name : 'Item';

    // Check if it's a new post (from auto-draft or new status)
    if ( $post_before->post_status === 'auto-draft' || $post_before->post_status === 'new' ) {
        snn_log_user_activity( "{$action_label} Created", $post_after->post_title, $post_id, 'post_created' );
    } else {
        snn_log_user_activity( "{$action_label} Updated", $post_after->post_title, $post_id, 'post_updated' );

        // Log status changes specifically
        if ( $post_before->post_status !== $post_after->post_status ) {
            snn_log_user_activity(
                "{$action_label} Status Changed from {$post_before->post_status} to {$post_after->post_status}",
                $post_after->post_title,
                $post_id,
                'post_status_change'
            );
        }
    }
}, 10, 3 );

// Post/Page trashed
add_action( 'wp_trash_post', function( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post || $post->post_type === 'snn_activity_log' ) {
        return;
    }
    $post_type = get_post_type_object( $post->post_type );
    $action_label = $post_type ? $post_type->labels->singular_name : 'Item';
    snn_log_user_activity( "{$action_label} Trashed", $post->post_title, $post_id, 'post_trashed' );
});

// Post/Page restored from trash
add_action( 'untrashed_post', function( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post || $post->post_type === 'snn_activity_log' ) {
        return;
    }
    $post_type = get_post_type_object( $post->post_type );
    $action_label = $post_type ? $post_type->labels->singular_name : 'Item';
    snn_log_user_activity( "{$action_label} Restored from Trash", $post->post_title, $post_id, 'post_restored' );
});

// Post/Page deleted permanently
add_action( 'delete_post', function( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post || $post->post_type === 'snn_activity_log' ) {
        return;
    }
    $post_type = get_post_type_object( $post->post_type );
    $action_label = $post_type ? $post_type->labels->singular_name : 'Item';
    snn_log_user_activity( "{$action_label} Deleted Permanently", $post->post_title, $post_id, 'post_deleted' );
});

// Revision restored
add_action( 'wp_restore_post_revision', function( $post_id, $revision_id ) {
    $post = get_post( $post_id );
    if ( $post ) {
        snn_log_user_activity( 
            "Revision Restored", 
            "{$post->post_title} (Revision #{$revision_id})", 
            $post_id, 
            'revision_restored' 
        );
    }
}, 10, 2 );

// Bulk actions for posts
add_filter( 'handle_bulk_actions-edit-post', function( $redirect_to, $action, $post_ids ) {
    if ( ! empty( $post_ids ) ) {
        $count = count( $post_ids );
        snn_log_user_activity( 
            "Bulk Action: {$action}", 
            "{$count} posts affected", 
            0, 
            'bulk_action' 
        );
    }
    return $redirect_to;
}, 10, 3 );

// Bulk actions for pages
add_filter( 'handle_bulk_actions-edit-page', function( $redirect_to, $action, $post_ids ) {
    if ( ! empty( $post_ids ) ) {
        $count = count( $post_ids );
        snn_log_user_activity( 
            "Bulk Action: {$action}", 
            "{$count} pages affected", 
            0, 
            'bulk_action' 
        );
    }
    return $redirect_to;
}, 10, 3 );

// =============================================================================
// Custom Field / Post Meta Tracking
// Tracks all meta changes (updated, added, deleted) with smart deduplication.
// Uses a BEFORE hook (update_post_meta) to snapshot the old value, then an
// AFTER hook (updated_post_meta) to record the change.  All changes are buffered
// in a static array and flushed on shutdown — so rapid-fire meta saves (many
// keys saved at once) produce ONE log entry per post.
// =============================================================================

/**
 * Internal buffer for collecting meta changes during a single request.
 * Structure: [ post_id => [ 'added' => [key => value], 'updated' => [key => [old,new]], 'deleted' => [key => old_value] ] ]
 *
 * @param string     $action     'get', 'reset', 'added', 'updated', 'deleted'.
 * @param int|null   $post_id    Post ID.
 * @param string     $meta_key   Meta key.
 * @param mixed|null $old_value  Old meta value (for updated/deleted).
 * @param mixed|null $new_value  New meta value (for added/updated).
 * @return array|void
 */
function snn_meta_change_buffer( $action = 'get', $post_id = null, $meta_key = '', $old_value = null, $new_value = null ) {
    static $buffer = array();

    if ( $action === 'reset' ) {
        $buffer = array();
        return;
    }

    if ( $action === 'get' ) {
        return $buffer;
    }

    if ( $post_id === null || $meta_key === '' ) {
        return;
    }

    if ( ! isset( $buffer[ $post_id ] ) ) {
        $buffer[ $post_id ] = array(
            'added'   => array(),
            'updated' => array(),
            'deleted' => array(),
        );
    }

    if ( $action === 'added' ) {
        // If the same key was already "deleted" in this request, treat as update instead
        if ( isset( $buffer[ $post_id ]['deleted'][ $meta_key ] ) ) {
            $buffer[ $post_id ]['updated'][ $meta_key ] = array(
                'old' => $buffer[ $post_id ]['deleted'][ $meta_key ],
                'new' => $new_value,
            );
            unset( $buffer[ $post_id ]['deleted'][ $meta_key ] );
        } else {
            $buffer[ $post_id ]['added'][ $meta_key ] = $new_value;
        }
    } elseif ( $action === 'updated' ) {
        // If the same key was already "added" in this request, update the added value instead
        if ( isset( $buffer[ $post_id ]['added'][ $meta_key ] ) ) {
            $buffer[ $post_id ]['added'][ $meta_key ] = $new_value;
        } else {
            $buffer[ $post_id ]['updated'][ $meta_key ] = array(
                'old' => $old_value,
                'new' => $new_value,
            );
        }
    } elseif ( $action === 'deleted' ) {
        // If the same key was "added" in this request, just remove it from added (net zero)
        if ( isset( $buffer[ $post_id ]['added'][ $meta_key ] ) ) {
            unset( $buffer[ $post_id ]['added'][ $meta_key ] );
        } elseif ( isset( $buffer[ $post_id ]['updated'][ $meta_key ] ) ) {
            // If it was updated, change to deleted (old value was the pre-update value)
            $buffer[ $post_id ]['deleted'][ $meta_key ] = $buffer[ $post_id ]['updated'][ $meta_key ]['old'];
            unset( $buffer[ $post_id ]['updated'][ $meta_key ] );
        } else {
            $buffer[ $post_id ]['deleted'][ $meta_key ] = $old_value;
        }
    }
}

/**
 * Determine if a meta key should be skipped (internal WordPress bookkeeping).
 *
 * @param string $meta_key The meta key to check.
 * @return bool True if the key should be skipped.
 */
function snn_should_skip_meta_key( $meta_key ) {
    // Skip our own activity log meta
    if ( $meta_key === 'log_type' ) {
        return true;
    }

    // Skip WordPress internal bookkeeping / locking fields
    $skip_prefixes = array(
        '_edit_lock',
        '_edit_last',
        '_wp_old_slug',
        '_wp_old_date',
        '_encloseme',
        '_pingme',
        '_wp_trash_meta_status',
        '_wp_trash_meta_time',
        '_wp_desired_post_slug',
    );

    foreach ( $skip_prefixes as $prefix ) {
        if ( strpos( $meta_key, $prefix ) === 0 ) {
            return true;
        }
    }

    return false;
}

/**
 * Format a meta value for logging: truncate long values, serialize arrays.
 *
 * @param mixed $value The meta value.
 * @return string Formatted value.
 */
function snn_format_meta_value( $value, $name = '' ) {
    $value = snn_hide_secrets( $value, $name );
    if ( is_null( $value ) ) {
        return 'NULL';
    }
    if ( is_bool( $value ) ) {
        return $value ? 'TRUE' : 'FALSE';
    }
    if ( is_array( $value ) || is_object( $value ) ) {
        $serialized = serialize( $value );
        if ( strlen( $serialized ) > 200 ) {
            return substr( $serialized, 0, 200 ) . '...[truncated]';
        }
        return $serialized;
    }
    $str = (string) $value;
    if ( strlen( $str ) > 200 ) {
        return substr( $str, 0, 200 ) . '...[truncated]';
    }
    return $str;
}

/**
 * Shared static store for old meta value snapshots.
 * Snapshot old values BEFORE they are overwritten, retrieve them AFTER.
 * Both setter and getter share the same static variable via this single function.
 *
 * @param string     $action    'set' to store old value, 'get' to retrieve and clear.
 * @param int        $post_id   Post ID.
 * @param string     $meta_key  Meta key.
 * @param mixed|null $value     The value to store (only used with 'set').
 * @return mixed|null The old value when action is 'get', or null.
 */
function snn_meta_old_value_snapshot( $action, $post_id = 0, $meta_key = '', $value = null ) {
    static $snapshots = array();
    $snapshot_key = $post_id . ':' . $meta_key;

    if ( $action === 'set' ) {
        $snapshots[ $snapshot_key ] = $value;
        return null;
    }

    // 'get' — retrieve and clear
    $old_value = isset( $snapshots[ $snapshot_key ] ) ? $snapshots[ $snapshot_key ] : null;
    unset( $snapshots[ $snapshot_key ] );
    return $old_value;
}

/**
 * Flush the meta change buffer and write consolidated log entries.
 * Called on WordPress shutdown (the latest possible hook).
 */
function snn_flush_meta_change_buffer() {
    $buffer = snn_meta_change_buffer( 'get' );

    if ( empty( $buffer ) ) {
        return;
    }

    foreach ( $buffer as $post_id => $changes ) {
        $post = get_post( $post_id );
        if ( ! $post || $post->post_type === 'snn_activity_log' ) {
            continue;
        }

        $post_type_obj = get_post_type_object( $post->post_type );
        $post_label    = $post_type_obj ? $post_type_obj->labels->singular_name : 'Item';
        $post_title    = $post->post_title ?: '(no title)';

        $total_changes = count( $changes['added'] ) + count( $changes['updated'] ) + count( $changes['deleted'] );
        if ( $total_changes === 0 ) {
            continue;
        }

        // Build a detailed description
        $details  = "Post: {$post_title} (ID: {$post_id})\n";
        $details .= "Total fields changed: {$total_changes}\n";

        // List added fields
        if ( ! empty( $changes['added'] ) ) {
            $details .= "\n--- Fields Added (" . count( $changes['added'] ) . ") ---\n";
            foreach ( $changes['added'] as $key => $value ) {
                $details .= "  + {$key}: " . snn_format_meta_value( $value, $key ) . "\n";
            }
        }

        // List updated fields
        if ( ! empty( $changes['updated'] ) ) {
            $details .= "\n--- Fields Updated (" . count( $changes['updated'] ) . ") ---\n";
            foreach ( $changes['updated'] as $key => $vals ) {
                $details .= "  ~ {$key}: [" . snn_format_meta_value( $vals['old'], $key ) . "] → [" . snn_format_meta_value( $vals['new'], $key ) . "]\n";
            }
        }

        // List deleted fields
        if ( ! empty( $changes['deleted'] ) ) {
            $details .= "\n--- Fields Deleted (" . count( $changes['deleted'] ) . ") ---\n";
            foreach ( $changes['deleted'] as $key => $old_val ) {
                $details .= "  - {$key}: was [" . snn_format_meta_value( $old_val, $key ) . "]\n";
            }
        }

        // Determine the primary log type based on what changed most
        $has_updates = ! empty( $changes['updated'] );
        $has_adds    = ! empty( $changes['added'] );
        $has_deletes = ! empty( $changes['deleted'] );

        if ( $has_updates ) {
            $action   = "{$post_label} Custom Fields Updated";
            $log_type = 'custom_field_updated';
        } elseif ( $has_adds ) {
            $action   = "{$post_label} Custom Fields Added";
            $log_type = 'custom_field_added';
        } else {
            $action   = "{$post_label} Custom Fields Deleted";
            $log_type = 'custom_field_deleted';
        }

        // Only log if the relevant type is enabled
        if ( snn_is_log_type_enabled( $log_type ) ) {
            snn_log_user_activity( $action, $details, $post_id, $log_type );
        }
    }

    // Reset buffer after flushing
    snn_meta_change_buffer( 'reset' );
}

// Hook: Snapshot old value BEFORE meta is updated (while old value still in DB)
add_action( 'update_post_meta', function( $meta_id, $post_id, $meta_key, $meta_value ) {
    if ( snn_should_skip_meta_key( $meta_key ) ) {
        return;
    }
    // get_post_meta() still returns the old value at this point (before DB write)
    snn_meta_old_value_snapshot( 'set', $post_id, $meta_key, get_post_meta( $post_id, $meta_key, true ) );
}, 5, 4 );

// Hook: Custom field updated (AFTER DB write)
add_action( 'updated_post_meta', function( $meta_id, $post_id, $meta_key, $meta_value ) {
    if ( snn_should_skip_meta_key( $meta_key ) ) {
        return;
    }

    // Retrieve the old value that was snapshotted by update_post_meta hook
    $old_value = snn_meta_old_value_snapshot( 'get', $post_id, $meta_key );

    // Skip if the value didn't actually change
    if ( $old_value === $meta_value ) {
        return;
    }

    // Preserve existing featured_image_changed logging (backward compatibility)
    if ( $meta_key === '_thumbnail_id' ) {
        $post = get_post( $post_id );
        if ( $post && $post->post_type !== 'snn_activity_log' ) {
            snn_log_user_activity( 'Featured Image Changed', $post->post_title, $post_id, 'featured_image_changed' );
        }
    }

    snn_meta_change_buffer( 'updated', $post_id, $meta_key, $old_value, $meta_value );
}, 10, 4 );

// Hook: Custom field added
add_action( 'added_post_meta', function( $meta_id, $post_id, $meta_key, $meta_value ) {
    if ( snn_should_skip_meta_key( $meta_key ) ) {
        return;
    }

    // Preserve existing featured image logging
    if ( $meta_key === '_thumbnail_id' ) {
        $post = get_post( $post_id );
        if ( $post && $post->post_type !== 'snn_activity_log' ) {
            snn_log_user_activity( 'Featured Image Added', $post->post_title, $post_id, 'featured_image_changed' );
        }
    }

    snn_meta_change_buffer( 'added', $post_id, $meta_key, null, $meta_value );
}, 10, 4 );

// Hook: Custom field deleted
add_action( 'deleted_post_meta', function( $meta_ids, $post_id, $meta_key, $meta_value ) {
    if ( snn_should_skip_meta_key( $meta_key ) ) {
        return;
    }

    // Preserve existing featured image logging
    if ( $meta_key === '_thumbnail_id' ) {
        $post = get_post( $post_id );
        if ( $post && $post->post_type !== 'snn_activity_log' ) {
            snn_log_user_activity( 'Featured Image Removed', $post->post_title, $post_id, 'featured_image_changed' );
        }
    }

    snn_meta_change_buffer( 'deleted', $post_id, $meta_key, $meta_value, null );
}, 10, 4 );

// Flush the meta change buffer on shutdown (after all meta operations in the request)
add_action( 'shutdown', 'snn_flush_meta_change_buffer', 100 );

// Reusable block (wp_block) created or updated
add_action( 'save_post_wp_block', function( $post_id, $post, $update ) {
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
        return;
    }
    $action = $update ? 'Reusable Block Updated' : 'Reusable Block Created';
    snn_log_user_activity( $action, $post->post_title, $post_id, 'reusable_block_updated' );
}, 10, 3 );

// Media uploads
add_action( 'add_attachment', function( $attachment_id ) {
    $attachment = get_post( $attachment_id );
    if ( $attachment ) {
        snn_log_user_activity( 'Media Uploaded', $attachment->post_title, $attachment_id, 'attachment_uploaded' );
    }
});

// Media deleted
add_action( 'delete_attachment', function( $attachment_id ) {
    $attachment = get_post( $attachment_id );
    if ( $attachment ) {
        snn_log_user_activity( 'Media Deleted', $attachment->post_title, $attachment_id, 'attachment_deleted' );
    }
});

// Media updated
add_action( 'edit_attachment', function( $attachment_id ) {
    $attachment = get_post( $attachment_id );
    if ( $attachment ) {
        snn_log_user_activity( 'Media Updated', $attachment->post_title, $attachment_id, 'attachment_updated' );
    }
});

// Comment posted
add_action( 'comment_post', function( $comment_id, $comment_approved, $commentdata ) {
    $post = get_post( $commentdata['comment_post_ID'] );
    $post_title = $post ? $post->post_title : 'Unknown Post';
    snn_log_user_activity( 'Comment Posted', $post_title, $comment_id, 'comment_posted' );
}, 10, 3 );

// Comment status transitions
add_action( 'transition_comment_status', function( $new_status, $old_status, $comment ) {
    if ( $new_status === $old_status ) {
        return;
    }

    $post = get_post( $comment->comment_post_ID );
    $post_title = $post ? $post->post_title : 'Unknown Post';

    switch ( $new_status ) {
        case 'approved':
            snn_log_user_activity( 'Comment Approved', $post_title, $comment->comment_ID, 'comment_approved' );
            break;
        case 'unapproved':
            snn_log_user_activity( 'Comment Unapproved', $post_title, $comment->comment_ID, 'comment_unapproved' );
            break;
        case 'trash':
            snn_log_user_activity( 'Comment Trashed', $post_title, $comment->comment_ID, 'comment_trashed' );
            break;
        case 'spam':
            snn_log_user_activity( 'Comment Marked as Spam', $post_title, $comment->comment_ID, 'comment_spammed' );
            break;
    }
}, 10, 3 );

// Comment deleted
add_action( 'deleted_comment', function( $comment_id, $comment ) {
    $post = get_post( $comment->comment_post_ID );
    $post_title = $post ? $post->post_title : 'Unknown Post';
    snn_log_user_activity( 'Comment Deleted', $post_title, $comment_id, 'comment_deleted' );
}, 10, 2 );

// Plugin activated
add_action( 'activated_plugin', function( $plugin ) {
    $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin );
    snn_log_user_activity( 'Plugin Activated', $plugin_data['Name'] ?? 'Unknown Plugin', 0, 'plugin_activated' );
});

// Plugin deactivated
add_action( 'deactivated_plugin', function( $plugin ) {
    $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin );
    snn_log_user_activity( 'Plugin Deactivated', $plugin_data['Name'] ?? 'Unknown Plugin', 0, 'plugin_deactivated' );
});

// Plugin deleted
add_action( 'deleted_plugin', function( $plugin_file, $deleted ) {
    if ( $deleted ) {
        snn_log_user_activity( 'Plugin Deleted', $plugin_file, 0, 'plugin_deleted' );
    }
}, 10, 2 );

// Theme switched
add_action( 'switch_theme', function( $new_name, $new_theme, $old_theme ) {
    $old_name = $old_theme->get( 'Name' );
    snn_log_user_activity( "Theme Switched from {$old_name} to {$new_name}", $new_name, 0, 'theme_switched' );
}, 10, 3 );

// Theme deleted
add_action( 'delete_theme', function( $stylesheet ) {
    $theme = wp_get_theme( $stylesheet );
    $theme_name = $theme->exists() ? $theme->get( 'Name' ) : $stylesheet;
    snn_log_user_activity( 'Theme Deleted', $theme_name, 0, 'theme_deleted' );
});

// Theme updated, Core updated, Plugin installed, Theme installed, Plugin updated
add_action( 'upgrader_process_complete', function( $upgrader_object, $options ) {
    // Theme updates
    if ( $options['action'] == 'update' && $options['type'] == 'theme' ) {
        if ( isset( $options['themes'] ) ) {
            foreach ( $options['themes'] as $theme ) {
                $theme_data = wp_get_theme( $theme );
                snn_log_user_activity( 'Theme Updated', $theme_data->get( 'Name' ), 0, 'theme_updated' );
            }
        }
    }
    
    // Core updates
    if ( $options['action'] == 'update' && $options['type'] == 'core' ) {
        snn_log_user_activity( 'WordPress Core Updated', 'Version ' . get_bloginfo( 'version' ), 0, 'core_updated' );
    }

    // Plugin installed
    if ( $options['action'] === 'install' && $options['type'] === 'plugin' ) {
        $plugin_info = isset( $upgrader_object->result['destination_name'] ) ? $upgrader_object->result['destination_name'] : '';
        if ( method_exists( $upgrader_object, 'plugin_info' ) ) {
            $plugin_file = $upgrader_object->plugin_info();
            if ( $plugin_file ) {
                $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file );
                $plugin_name = $plugin_data['Name'] ?? $plugin_file;
                snn_log_user_activity( 'Plugin Installed', $plugin_name, 0, 'plugin_installed' );
            }
        } elseif ( $plugin_info ) {
            snn_log_user_activity( 'Plugin Installed', $plugin_info, 0, 'plugin_installed' );
        }
    }

    // Theme installed
    if ( $options['action'] === 'install' && $options['type'] === 'theme' ) {
        if ( method_exists( $upgrader_object, 'theme_info' ) ) {
            $theme_info = $upgrader_object->theme_info();
            if ( $theme_info ) {
                snn_log_user_activity( 'Theme Installed', $theme_info->get( 'Name' ), 0, 'theme_installed' );
            }
        } elseif ( isset( $upgrader_object->result['destination_name'] ) ) {
            snn_log_user_activity( 'Theme Installed', $upgrader_object->result['destination_name'], 0, 'theme_installed' );
        }
    }

    // Plugin updated
    if ( $options['action'] === 'update' && $options['type'] === 'plugin' ) {
        if ( isset( $options['plugins'] ) ) {
            foreach ( $options['plugins'] as $plugin ) {
                $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin );
                $plugin_name = $plugin_data['Name'] ?? $plugin;
                $plugin_version = $plugin_data['Version'] ?? 'unknown';
                snn_log_user_activity( 
                    'Plugin Updated', 
                    "{$plugin_name} to v{$plugin_version}", 
                    0, 
                    'plugin_updated' 
                );
            }
        }
    }
}, 10, 2 );

// Widget updated (detects save/remove actions in sidebar admin)
add_action( 'sidebar_admin_setup', function() {
    if ( isset( $_POST['savewidget'] ) || isset( $_POST['removewidget'] ) ) {
        $action = isset( $_POST['savewidget'] ) ? 'Widget Updated' : 'Widget Removed';
        $widget_id = $_POST['widget-id'] ?? 'Unknown Widget';
        snn_log_user_activity( $action, $widget_id, 0, 'widget_updated' );
    }
});

// Menu updated
add_action( 'wp_update_nav_menu', function( $menu_id ) {
    $menu = wp_get_nav_menu_object( $menu_id );
    if ( $menu ) {
        snn_log_user_activity( 'Menu Updated', $menu->name, $menu_id, 'menu_updated' );
    }
});

/**
 * Options that are rewritten constantly by WordPress itself and carry no audit value.
 * The 'cron' option in particular is re-serialized on almost every request as events are
 * rescheduled, which floods the log with huge, unreadable serialized blobs.
 *
 * @param string $option_name The option being updated.
 * @return bool True when the option should never produce an 'Option Updated' entry.
 */
function snn_should_skip_option_name( $option_name ) {
    // Transients and site transients are cache data, not settings
    if ( strpos( $option_name, '_transient_' ) === 0
        || strpos( $option_name, '_site_transient_' ) === 0 ) {
        return true;
    }

    $skip_options = array(
        'cron',                       // WP cron schedule array - rewritten constantly
        'doing_cron',
        'auto_updater.lock',
        'core_updater.lock',
        'db_upgraded',
        'recovery_mode_email_last_sent',
        'can_compress_scripts',
        'nonce_key',
        'nonce_salt',
    );

    /**
     * Filter the list of option names excluded from activity logging.
     *
     * @param array  $skip_options Option names to ignore.
     * @param string $option_name  The option currently being evaluated.
     */
    $skip_options = apply_filters( 'snn_activity_log_skip_options', $skip_options, $option_name );

    return in_array( $option_name, $skip_options, true );
}

// Dynamic Settings/Options updated tracking - LOG EVERYTHING when enabled!
add_action( 'updated_option', function( $option_name, $old_value, $value ) {
    // Only skip our own activity log settings to prevent infinite recursive logging
    if ( strpos( $option_name, 'snn_log_' ) === 0 || strpos( $option_name, 'snn_activity_log_' ) === 0 ) {
        return;
    }

    // Handle _transient_doing_cron separately
    if ( $option_name === '_transient_doing_cron' ) {
        if ( snn_is_log_type_enabled( 'transient_doing_cron_updated' ) ) {
            $old_value_display = snn_format_option_value( $old_value, $option_name );
            $new_value_display = snn_format_option_value( $value, $option_name );
            
            $log_message = "Transient Doing Cron Updated";
            $log_details = "Option: {$option_name}\nOld Value: {$old_value_display}\nNew Value: {$new_value_display}";
            
            snn_log_user_activity( $log_message, $log_details, 0, 'transient_doing_cron_updated' );
        }
        return;
    }

    // Skip machine-generated, high-churn options (cron, transients, locks, ...)
    if ( snn_should_skip_option_name( $option_name ) ) {
        return;
    }

    // Only log if option_updated is enabled
    if ( ! snn_is_log_type_enabled( 'option_updated' ) ) {
        return;
    }

    // Create a detailed log message with old and new values - LOG EVERYTHING ELSE!
    $old_value_display = snn_format_option_value( $old_value, $option_name );
    $new_value_display = snn_format_option_value( $value, $option_name );
    
    $log_message = "Option Updated: {$option_name}";
    $log_details = "Option: {$option_name}\nOld Value: {$old_value_display}\nNew Value: {$new_value_display}";

    // Log the option update - NO MORE FILTERING!
    snn_log_user_activity( $log_message, $log_details, 0, 'option_updated' );
}, 10, 3 );

// Permalink structure changed
add_action( 'update_option_permalink_structure', function( $old_value, $new_value ) {
    if ( $old_value !== $new_value ) {
        $old_display = empty( $old_value ) ? 'Plain' : $old_value;
        $new_display = empty( $new_value ) ? 'Plain' : $new_value;
        snn_log_user_activity( 
            "Permalink Structure Changed", 
            "From '{$old_display}' to '{$new_display}'", 
            0, 
            'permalink_changed' 
        );
    }
}, 10, 2 );

// Site URL changed
add_action( 'update_option_siteurl', function( $old_value, $new_value ) {
    if ( $old_value !== $new_value ) {
        snn_log_user_activity( 
            'Site URL Changed', 
            "From '{$old_value}' to '{$new_value}'", 
            0, 
            'site_url_changed' 
        );
    }
}, 10, 2 );

// Home URL changed
add_action( 'update_option_home', function( $old_value, $new_value ) {
    if ( $old_value !== $new_value ) {
        snn_log_user_activity( 
            'Home URL Changed', 
            "From '{$old_value}' to '{$new_value}'", 
            0, 
            'site_url_changed' 
        );
    }
}, 10, 2 );

// Admin email changed
add_action( 'update_option_admin_email', function( $old_value, $new_value ) {
    if ( $old_value !== $new_value ) {
        snn_log_user_activity( 
            'Admin Email Changed', 
            "From '{$old_value}' to '{$new_value}'", 
            0, 
            'admin_email_changed' 
        );
    }
}, 10, 2 );

// Customizer saved
add_action( 'customize_save_after', function( $manager ) {
    snn_log_user_activity( 'Customizer Settings Saved', 'Theme Customization', 0, 'customizer_saved' );
});

// Export performed
add_action( 'export_wp', function( $args ) {
    $content = $args['content'] ?? 'all';
    snn_log_user_activity( 'WordPress Export Performed', "Content: {$content}", 0, 'export_performed' );
});

// File edited (e.g., theme/plugin editor)
add_action( 'wp_redirect', function( $location ) {
    // This hook is triggered before redirect, allowing us to check POST data.
    if ( isset( $_POST['action'] ) && $_POST['action'] === 'update' && isset( $_POST['file'] ) ) {
        $file = sanitize_text_field( $_POST['file'] );
        snn_log_user_activity( 'File Edited', $file, 0, 'file_edited' );
    }
    return $location; // Always return the location to ensure redirect continues.
});

// Term created (categories, tags, custom taxonomies)
add_action( 'created_term', function( $term_id, $tt_id, $taxonomy ) {
    $term = get_term( $term_id, $taxonomy );
    if ( $term && ! is_wp_error( $term ) ) {
        snn_log_user_activity( "Term Created in {$taxonomy}", $term->name, $term_id, 'term_created' );
    }
}, 10, 3 );

// Term edited
add_action( 'edited_term', function( $term_id, $tt_id, $taxonomy ) {
    $term = get_term( $term_id, $taxonomy );
    if ( $term && ! is_wp_error( $term ) ) {
        snn_log_user_activity( "Term Updated in {$taxonomy}", $term->name, $term_id, 'term_edited' );
    }
}, 10, 3 );

// Term deleted
add_action( 'delete_term', function( $term_id, $tt_id, $taxonomy, $deleted_term ) {
    if ( $deleted_term ) {
        snn_log_user_activity( "Term Deleted from {$taxonomy}", $deleted_term->name, $term_id, 'term_deleted' );
    }
}, 10, 4 );

// Privacy requests (export and erase personal data)
add_action( 'wp_privacy_personal_data_export_file_created', function( $request_id ) {
    snn_log_user_activity( 'Privacy Data Export Created', "Request ID: {$request_id}", $request_id, 'privacy_request' );
});

add_action( 'wp_privacy_personal_data_erased', function( $request_id ) {
    snn_log_user_activity( 'Privacy Data Erased', "Request ID: {$request_id}", $request_id, 'privacy_erase' );
});

// Application passwords (creation and deletion)
add_action( 'wp_create_application_password', function( $user_id, $new_item ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        snn_log_user_activity( 'Application Password Created', $user->user_login, $user_id, 'application_password' );
    }
}, 10, 2 );

add_action( 'wp_delete_application_password', function( $user_id, $item ) {
    $user = get_user_by( 'id', $user_id );
    if ( $user ) {
        snn_log_user_activity( 'Application Password Deleted', $user->user_login, $user_id, 'application_password' );
    }
}, 10, 2 );

// XML-RPC access logging
add_action( 'xmlrpc_call', function( $method ) {
    snn_log_user_activity( 'XML-RPC Call', $method, 0, 'xmlrpc_access' );
});

// REST API authentication failures
add_filter( 'rest_authentication_errors', function( $result ) {
    if ( is_wp_error( $result ) ) {
        $error_message = $result->get_error_message();
        snn_log_user_activity( 
            'REST API Auth Failed', 
            $error_message, 
            0, 
            'rest_api_auth' 
        );
    }
    return $result;
}, 99 );

// REST API — dynamic per-method tracking of all endpoints
// Each HTTP method (GET, POST, PUT, PATCH, DELETE) can be toggled independently.
add_action( 'rest_api_init', function() {
    if ( ! get_option( 'snn_activity_log_enable', 1 ) ) {
        return;
    }

    // Map HTTP methods to their log-type keys
    $method_log_map = array(
        'GET'    => 'rest_api_get',
        'POST'   => 'rest_api_post',
        'PUT'    => 'rest_api_put',
        'PATCH'  => 'rest_api_patch',
        'DELETE' => 'rest_api_delete',
    );

    // Only register the filter if at least one method is enabled
    $any_enabled = false;
    foreach ( $method_log_map as $log_type ) {
        if ( snn_is_log_type_enabled( $log_type ) ) {
            $any_enabled = true;
            break;
        }
    }
    if ( ! $any_enabled ) {
        return;
    }

    add_filter( 'rest_pre_dispatch', function( $result, $server, $request ) use ( $method_log_map ) {
        $method   = strtoupper( $request->get_method() );
        $log_type = isset( $method_log_map[ $method ] ) ? $method_log_map[ $method ] : '';

        // Skip if this method has no log type or is disabled
        if ( empty( $log_type ) || ! snn_is_log_type_enabled( $log_type ) ) {
            return $result;
        }

        $route  = $request->get_route();

        // Build a human-readable action label
        $action = 'REST API ' . $method . ': ' . $route;

        // Collect query parameters
        $query_params = $request->get_query_params();
        // Remove internal WP REST params that clutter logs
        unset( $query_params['_wpnonce'], $query_params['_locale'] );

        // Collect body params for write operations
        $body_params = array();
        if ( in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
            $body_params = $request->get_body_params();
            // Sanitize: remove sensitive fields
            foreach ( array( 'password', 'pass', 'user_pass', 'secret', 'token', 'key', 'auth' ) as $sensitive ) {
                if ( isset( $body_params[ $sensitive ] ) ) {
                    $body_params[ $sensitive ] = '***REDACTED***';
                }
            }
            // Also scrub JSON body
            $json_params = $request->get_json_params();
            if ( is_array( $json_params ) ) {
                foreach ( array( 'password', 'pass', 'user_pass', 'secret', 'token', 'key', 'auth' ) as $sensitive ) {
                    if ( isset( $json_params[ $sensitive ] ) ) {
                        $json_params[ $sensitive ] = '***REDACTED***';
                    }
                }
                if ( ! empty( $json_params ) ) {
                    $body_params = array_merge( $body_params, $json_params );
                }
            }
        }

        // Build detail string
        $details  = 'Method: ' . $method . "\n";
        $details .= 'Route: ' . $route . "\n";
        $details .= 'Namespace: ' . ( preg_match( '#^/([^/]+)#', $route, $m ) ? $m[1] : 'unknown' ) . "\n";

        if ( ! empty( $query_params ) ) {
            $formatted_qp = array();
            foreach ( $query_params as $k => $v ) {
                $formatted_qp[] = $k . '=' . ( is_array( $v ) ? implode( ',', $v ) : $v );
            }
            $details .= 'Query Params: ' . implode( ' | ', $formatted_qp ) . "\n";
        }

        if ( ! empty( $body_params ) ) {
            $formatted_bp = array();
            foreach ( $body_params as $k => $v ) {
                if ( is_array( $v ) || is_object( $v ) ) {
                    $v = wp_json_encode( $v );
                }
                // Truncate very large values
                if ( is_string( $v ) && strlen( $v ) > 300 ) {
                    $v = substr( $v, 0, 300 ) . '...[truncated]';
                }
                $formatted_bp[] = $k . ': ' . $v;
            }
            $details .= 'Body: ' . implode( ' | ', $formatted_bp ) . "\n";
        }

        snn_log_user_activity( $action, $details, 0, $log_type );

        return $result;
    }, 10, 3 );
}, 5 );

// Cron executed - logs when WP cron runs
add_action( 'wp_loaded', function() {
    if ( defined( 'DOING_CRON' ) && DOING_CRON && snn_is_log_type_enabled( 'cron_executed' ) ) {
        // Use shutdown to log at the end of cron execution
        add_action( 'shutdown', function() {
            // Only log once per cron run using a static flag
            static $logged = false;
            if ( ! $logged ) {
                $logged = true;
                snn_log_user_activity( 'Cron Job Executed', 'WordPress Scheduled Tasks', 0, 'cron_executed' );
            }
        }, 999 );
    }
});

// Database query errors
add_action( 'init', function() {
    if ( ! snn_is_log_type_enabled( 'db_query_error' ) ) {
        return;
    }
    
    // Only enable for logged-in users with admin capability to avoid performance issues
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    global $wpdb;
    
    // Log database errors using the $wpdb->last_error check
    add_action( 'shutdown', function() {
        global $wpdb;
        if ( ! empty( $wpdb->last_error ) ) {
            // Avoid logging the same error multiple times
            static $logged_errors = array();
            $error_hash = md5( $wpdb->last_error );
            
            if ( ! isset( $logged_errors[ $error_hash ] ) ) {
                $logged_errors[ $error_hash ] = true;
                snn_log_user_activity( 
                    'Database Query Error', 
                    substr( $wpdb->last_error, 0, 200 ), 
                    0, 
                    'db_query_error' 
                );
            }
        }
    });
});

// Database optimization - hook into common optimization actions
add_action( 'wp_ajax_wp_optimize_database', function() {
    snn_log_user_activity( 'Database Optimization Initiated', 'Manual optimization via AJAX', 0, 'db_optimization' );
}, 1 );

// Hook for WP-Optimize plugin
add_action( 'wp_optimize_after_optimization', function() {
    snn_log_user_activity( 'Database Optimized', 'Optimization completed', 0, 'db_optimization' );
});

// Hook for when OPTIMIZE TABLE is run via phpMyAdmin or similar
add_action( 'admin_init', function() {
    if ( isset( $_GET['action'] ) && $_GET['action'] === 'optimize' && isset( $_GET['page'] ) ) {
        snn_log_user_activity( 'Database Optimization Requested', 'Admin optimization request', 0, 'db_optimization' );
    }
});

/**
 * Replaces keys, passwords and tokens by "[hidden]", at every depth of a value. Known by the name they are stored under, and
 * by how they look (sk-…, AIza…, a private key).
 */
function snn_hide_secrets( $value, $name = '' ) {
    $secret = preg_match( '/pass(word|wd|phrase)?$|pass_|_pass|pwd|secret|token|credential|private|licen[sc]e|salt|nonce_key|auth_?key|(api|access|consumer|site|service|account|client)[_-]?(key|id|json)|(^|_)keys?$/i', (string) $name );
    if ( is_object( $value ) ) {
        $value = get_object_vars( $value );
    }
    if ( is_array( $value ) ) {
        foreach ( $value as $key => $part ) {
            // A list under a secret name ("api_keys" => array( … )) is secret as a whole.
            $value[ $key ] = snn_hide_secrets( $part, $secret && is_scalar( $part ) ? $name : $key );
        }
        return $value;
    }
    if ( ! is_string( $value ) || '' === $value ) {
        return $value;
    }
    if ( $secret ) {
        return '[hidden]';
    }
    if ( is_serialized( $value ) ) {
        return snn_hide_secrets( unserialize( $value, array( 'allowed_classes' => false ) ), $name ); // phpcs:ignore
    }
    if ( in_array( $value[0], array( '{', '[' ), true ) && is_array( json_decode( $value, true ) ) ) {
        return wp_json_encode( snn_hide_secrets( json_decode( $value, true ), $name ) );
    }
    return preg_replace( array( '/-----BEGIN [^-]*PRIVATE KEY-----.*?(-----END [^-]*-----|$)/s', '/\b(sk|pk|rk|xox[abp]|ghp|gho|SG|key)[-_][A-Za-z0-9_\-.]{16,}/', '/\bAIza[A-Za-z0-9_\-]{20,}/', '/\bBearer\s+[A-Za-z0-9_\-.]{16,}/i' ), '[hidden]', $value );
}

/**
 * Formats option values for display in logs. Keys and passwords are hidden.
 *
 * @param mixed $value The option value to format.
 * @return string Formatted value for display.
 */
function snn_format_option_value( $value, $name = '' ) {
    $value = snn_hide_secrets( $value, $name );

    if ( is_null( $value ) ) {
        return 'NULL';
    }
    
    if ( is_bool( $value ) ) {
        return $value ? 'TRUE' : 'FALSE';
    }
    
    if ( is_array( $value ) || is_object( $value ) ) {
        return snn_truncate_option_value( serialize( $value ) );
    }

    return snn_truncate_option_value( (string) $value );
}

/**
 * Caps an option value at a sane length so a single log row cannot store tens of
 * kilobytes (e.g. 'rewrite_rules', which serializes every rule on the site).
 * The original length is kept in the suffix so the entry stays meaningful.
 *
 * @param string $value The already stringified option value.
 * @return string Value, truncated if it exceeded the limit.
 */
function snn_truncate_option_value( $value ) {
    /**
     * Filter the maximum stored length of a single option value in the activity log.
     *
     * @param int $max_length Maximum number of characters. Use 0 to disable truncation.
     */
    $max_length = (int) apply_filters( 'snn_activity_log_option_value_max_length', 5000 );

    if ( $max_length <= 0 ) {
        return $value;
    }

    $length = strlen( $value );
    if ( $length <= $max_length ) {
        return $value;
    }

    return substr( $value, 0, $max_length ) . "
...[truncated, {$length} characters total]";
}
