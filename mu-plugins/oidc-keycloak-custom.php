<?php
/**
 * Plugin Name: OpenID Connect Client Customizations
 * Description: Provides customizations for the OpenID Connect Client plugin.
 *
 * @package  OpenidConnectGeneric_MuPlugin
 *
 * @link     https://github.com/daggerhart/openid-connect-generic
 */

error_log("OIDC Keycloak Custom Plugin Loaded!");

// If this file is called directly, abort.
if (!defined("WPINC")) {
    die();
}

/**
 * Modifies the OIDC login button text.
 *
 * @link https://github.com/daggerhart/openid-connect-generic#openid-connect-generic-login-button-text
 *
 * @param string $text The button text.
 *
 * @return string
 */
function oidc_keycloak_login_button_text($text)
{
    // @var array<mixed> $settings
    $settings = get_option("openid_connect_generic_settings", []);

    $text = !empty($settings["oidc_login_button_text"])
        ? strval($settings["oidc_login_button_text"])
        : __("Login with Keycloak", "oidc-keycloak-mu-plugin");

    return $text;
}
add_filter(
    "openid-connect-generic-login-button-text",
    "oidc_keycloak_login_button_text",
    10,
    1,
);

/**
 * Adds a new setting that allows an Administrator to set the button text from
 * the plugin settings screen.
 *
 * @link https://github.com/daggerhart/openid-connect-generic#openid-connect-generic-settings-fields
 *
 * @param array<mixed> $fields The array of settings fields.
 *
 * @return array<mixed>
 */
function oidc_keycloak_add_login_button_text_setting($fields)
{
    // @var array<mixed> $field_array
    $field_array = [
        "oidc_login_button_text" => [
            "title" => __("Login Button Text", "oidc-keycloak-mu-plugin"),
            "description" => __(
                "Set the login button label text.",
                "oidc-keycloak-mu-plugin",
            ),
            "type" => "text",
            "section" => "client_settings",
        ],
    ];

    // Prepend the field array with the new field to push it to the top of the settings screen.
    return $field_array + $fields;
}
add_filter(
    "openid-connect-generic-settings-fields",
    "oidc_keycloak_add_login_button_text_setting",
    10,
    1,
);

/**
 * Setting to indicate whether an IDP role mapping is required for user creation.
 *
 * @link https://github.com/daggerhart/openid-connect-generic#openid-connect-generic-settings-fields
 *
 * @param array<mixed> $fields The array of settings fields.
 *
 * @return array<mixed>
 */
function oidc_keycloak_add_require_idp_role_setting($fields)
{
    $fields["require_idp_user_role"] = [
        "title" => __(
            "Valid IDP User Role Required",
            "oidc-keycloak-mu-plugin",
        ),
        "description" => __(
            'When enabled, this will prevent users from being created if they don\'t have a valid mapped IDP to WordPress role.',
            "oidc-keycloak-mu-plugin",
        ),
        "type" => "checkbox",
        "section" => "user_settings",
    ];

    return $fields;
}
add_filter(
    "openid-connect-generic-settings-fields",
    "oidc_keycloak_add_require_idp_role_setting",
    10,
    1,
);

/**
 * Adds a new setting that allows configuration of the default role assigned
 * to users when no IDP role is provided.
 *
 * @link https://github.com/daggerhart/openid-connect-generic#openid-connect-generic-settings-fields
 *
 * @param array<mixed> $fields The array of settings fields.
 *
 * @return array<mixed>
 */
function oidc_keycloak_add_default_role_setting($fields)
{
    // @var WP_Roles $wp_roles_obj
    $wp_roles_obj = wp_roles();
    // @var array<string> $roles
    $roles = $wp_roles_obj->get_names();
    // Prepend a blank role as the default.
    array_unshift($roles, "-- None --");

    // Setting to specify default user role when no role is provided by the IDP.
    $fields["default_user_role"] = [
        "title" => __("Default New User Role", "oidc-keycloak-mu-plugin"),
        "description" => __(
            'Set the default role assigned to users when the IDP doesn\'t provide a role.',
            "oidc-keycloak-mu-plugin",
        ),
        "type" => "select",
        "options" => $roles,
        "section" => "user_settings",
    ];

    return $fields;
}
add_filter(
    "openid-connect-generic-settings-fields",
    "oidc_keycloak_add_default_role_setting",
    10,
    1,
);

/**
 * Adds new settings that allows mapping IDP roles to WordPress roles.
 *
 * @link https://github.com/daggerhart/openid-connect-generic#openid-connect-generic-settings-fields
 *
 * @param array<mixed> $fields The array of settings fields.
 *
 * @return array<mixed>
 */
function oidc_keycloak_role_mapping_setting($fields)
{
    // @var WP_Roles $wp_roles_obj
    $wp_roles_obj = wp_roles();
    // @var array<string> $roles
    $roles = $wp_roles_obj->get_names();

    foreach ($roles as $role) {
        $fields["oidc_idp_" . strtolower($role) . "_roles"] = [
            "title" => sprintf(
                __("IDP Role for WordPress %ss", "oidc-keycloak-mu-plugin"),
                $role,
            ),
            "description" => sprintf(
                __(
                    "Semi-colon(;) separated list of IDP roles to map to the %s WordPress role",
                    "oidc-keycloak-mu-plugin",
                ),
                $role,
            ),
            "type" => "text",
            "section" => "user_settings",
        ];
    }

    return $fields;
}
add_filter(
    "openid-connect-generic-settings-fields",
    "oidc_keycloak_role_mapping_setting",
    10,
    1,
);

/**
 * Determine whether user should be created using plugin settings & IDP identity.
 *
 * @param bool         $result     The plugin user creation test flag.
 * @param array<mixed> $user_claim The authenticated user's IDP Identity Token user claim.
 *
 * @return bool
 */
function oidc_keycloak_user_creation_test($result, $user_claim)
{
    // @var array<mixed> $settings
    $settings = get_option("openid_connect_generic_settings", []);

    // If the custom IDP role requirement setting is enabled validate user claim.
    if (
        !empty($settings["require_idp_user_role"]) &&
        boolval($settings["require_idp_user_role"])
    ) {
        // The default is to not create an account unless a mapping is found.
        $result = false;
        // @var WP_Roles $wp_roles_obj
        $wp_roles_obj = wp_roles();
        // @var array<string> $roles
        $roles = $wp_roles_obj->get_names();

        // Check the user claim for the `user-realm-role` key to lookup the WordPress role mapping.
        if (!empty($user_claim["groups"])) {
            foreach ($user_claim["groups"] as $idp_role) {
                foreach ($roles as $role_id => $role_name) {
                    if (
                        !empty(
                            $settings[
                                "oidc_idp_" . strtolower($role_name) . "_roles"
                            ]
                        )
                    ) {
                        if (
                            in_array(
                                $idp_role,
                                explode(
                                    ";",
                                    $settings[
                                        "oidc_idp_" .
                                            strtolower($role_name) .
                                            "_roles"
                                    ],
                                ),
                            )
                        ) {
                            $result = true;
                        }
                    }
                }
            }
        }
    }

    return $result;
}
add_filter(
    "openid-connect-generic-user-creation-test",
    "oidc_keycloak_user_creation_test",
    10,
    2,
);

/**
 * DEBUG: Log the user claim data to see what we're receiving from Keycloak.
 *
 * @param WP_User      $user       The authenticated user's WP_User object.
 * @param array<mixed> $user_claim The IDP provided Identity Token user claim array.
 *
 * @return void
 */
function oidc_keycloak_debug_user_claim($user, $user_claim)
{
    error_log("=== OIDC DEBUG: User Claim Data ===");
    error_log(print_r($user_claim, true));

    // Log the settings to see what mappings are configured
    $settings = get_option("openid_connect_generic_settings", []);
    error_log("=== OIDC DEBUG: Role Mapping Settings ===");
    $wp_roles_obj = wp_roles();
    $roles = $wp_roles_obj->get_names();
    foreach ($roles as $role_id => $role_name) {
        $setting_key = "oidc_idp_" . strtolower($role_name) . "_roles";
        if (!empty($settings[$setting_key])) {
            error_log("WordPress Role '{$role_name}' maps to IDP roles: {$settings[$setting_key]}");
        }
    }
    error_log("=== END OIDC DEBUG ===");
}
add_action(
    "openid-connect-generic-update-user-using-current-claim",
    "oidc_keycloak_debug_user_claim",
    5,
    2,
);
add_action(
    "openid-connect-generic-user-create",
    "oidc_keycloak_debug_user_claim",
    5,
    2,
);

/**
 * Set user role on based on IDP role after authentication.
 *
 * @param WP_User      $user       The authenticated user's WP_User object.
 * @param array<mixed> $user_claim The IDP provided Identity Token user claim array.
 *
 * @return void
 */
function oidc_keycloak_map_user_role($user, $user_claim)
{
    error_log("=== OIDC DEBUG: Starting role mapping for user {$user->user_login} ===");

    // @var WP_Roles $wp_roles_obj
    $wp_roles_obj = wp_roles();
    // @var array<string> $roles
    $roles = $wp_roles_obj->get_names();
    // @var array<mixed> $settings
    $settings = get_option("openid_connect_generic_settings", []);

    // Check the user claim for the `user-realm-role` key to lookup the WordPress role for mapping.
    if (!empty($settings) && !empty($user_claim["groups"])) {
        error_log("OIDC DEBUG: Found groups in user claim");
        // @var int $role_count
        $role_count = 0;

        foreach ($user_claim["groups"] as $idp_role) {
            error_log("OIDC DEBUG: Processing IDP role: {$idp_role}");
            foreach ($roles as $role_id => $role_name) {
                if (
                    !empty(
                        $settings[
                            "oidc_idp_" . strtolower($role_name) . "_roles"
                        ]
                    )
                ) {
                    $mapped_roles = explode(
                        ";",
                        $settings[
                            "oidc_idp_" .
                                strtolower($role_name) .
                                "_roles"
                        ]
                    );
                    if (in_array($idp_role, $mapped_roles)) {
                        error_log("OIDC DEBUG: Assigning WordPress role '{$role_name}' (ID: {$role_id}) to user");

                        // SECURITY: Use set_role() for first role to remove all existing roles
                        // This ensures full sync with Keycloak - roles removed in Keycloak are removed in WordPress
                        if ($role_count === 0) {
                            error_log("OIDC DEBUG: Setting role (removes all existing roles): {$role_id}");
                            $user->set_role($role_id);
                        } else {
                            error_log("OIDC DEBUG: Adding additional role: {$role_id}");
                            $user->add_role($role_id);
                        }
                        $role_count++;
                    }
                }
            }
        }

        if (intval($role_count) == 0) {
            error_log("OIDC DEBUG: No roles matched, role_count = 0");
            if (!empty($settings["default_user_role"])) {
                error_log("OIDC DEBUG: Applying default role: {$settings["default_user_role"]}");
                if (boolval($settings["default_user_role"])) {
                    $user->set_role($settings["default_user_role"]);
                }
            } else {
                error_log("OIDC DEBUG: No default role configured, removing all roles");
                // SECURITY: If no roles match and no default, remove all roles
                $user->set_role('');
            }
        } else {
            error_log("OIDC DEBUG: Successfully assigned {$role_count} role(s)");
        }
    } else {
        if (empty($user_claim["groups"])) {
            error_log("OIDC DEBUG: No groups found in user claim!");
        }
        if (empty($settings)) {
            error_log("OIDC DEBUG: No OIDC settings found!");
        }
    }

    error_log("=== OIDC DEBUG: Finished role mapping ===");
}
add_action(
    "openid-connect-generic-update-user-using-current-claim",
    "oidc_keycloak_map_user_role",
    10,
    2,
);
add_action(
    "openid-connect-generic-user-create",
    "oidc_keycloak_map_user_role",
    10,
    2,
);

/**
 * Debug logout redirect URL
 *
 * @param string $redirect_url The redirect URL
 * @param string $requested_redirect_to The requested redirect URL
 * @param WP_User $user The user object
 * @return string
 */
function oidc_keycloak_debug_logout($redirect_url, $requested_redirect_to, $user)
{
    error_log("=== OIDC DEBUG: Logout redirect ===");
    error_log("OIDC DEBUG: redirect_url = " . $redirect_url);
    error_log("OIDC DEBUG: requested_redirect_to = " . $requested_redirect_to);

    // Check if user object is valid
    if (!$user || !is_a($user, 'WP_User')) {
        error_log("OIDC DEBUG: Invalid user object");
        return $redirect_url;
    }

    error_log("OIDC DEBUG: user_login = " . $user->user_login);
    error_log("OIDC DEBUG: user_id = " . $user->ID);

    // Check if user has OIDC token (logged in via OIDC)
    $has_oidc_token = get_user_meta($user->ID, 'openid-connect-generic-last-token-response', true);
    error_log("OIDC DEBUG: has_oidc_token = " . ($has_oidc_token ? 'yes' : 'no'));

    return $redirect_url;
}
add_filter(
    "logout_redirect",
    "oidc_keycloak_debug_logout",
    5,
    3
);

/**
 * Debug FINAL logout redirect URL after OIDC plugin processes it
 * Runs at priority 100 (after OIDC plugin at priority 99)
 *
 * @param string $redirect_url The redirect URL (potentially modified by OIDC plugin)
 * @param string $requested_redirect_to The requested redirect URL
 * @param WP_User $user The user object
 * @return string
 */
function oidc_keycloak_debug_final_logout($redirect_url, $requested_redirect_to, $user)
{
    error_log("=== OIDC DEBUG: FINAL logout redirect (after OIDC plugin) ===");
    error_log("OIDC DEBUG FINAL: redirect_url = " . $redirect_url);
    error_log("OIDC DEBUG FINAL: redirect_url length = " . strlen($redirect_url) . " characters");

    // Parse and log the redirect URL components
    $parsed = parse_url($redirect_url);
    if ($parsed) {
        error_log("OIDC DEBUG FINAL: scheme = " . ($parsed['scheme'] ?? 'none'));
        error_log("OIDC DEBUG FINAL: host = " . ($parsed['host'] ?? 'none'));
        error_log("OIDC DEBUG FINAL: path = " . ($parsed['path'] ?? 'none'));
        if (isset($parsed['query'])) {
            error_log("OIDC DEBUG FINAL: query length = " . strlen($parsed['query']) . " characters");
        }
    } else {
        error_log("OIDC DEBUG FINAL: WARNING - redirect_url failed to parse!");
    }

    return $redirect_url;
}
add_filter(
    "logout_redirect",
    "oidc_keycloak_debug_final_logout",
    100,
    3
);
