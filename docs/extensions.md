# Extending GV Suite

Keep each add-on in its own WordPress plugin and repository. The free package is complete on its own. Extensions declare metadata with filters during plugin loading, before the WordPress `init` hook. The free plugin never discovers files from external folders, downloads add-ons or checks a licence.

## Register a module

This example registers an opt-in module. Translate strings in your extension’s text domain. Use a unique slug containing lowercase ASCII letters, digits, underscores or hyphens, starting with a letter and between 2 and 40 characters long.

```php
add_filter( 'gv_suite_modules', static function ( $modules ) {
    $modules['local_notes'] = [
        'label' => __( 'Local notes', 'local-notes' ),
        'text'  => __( 'Show private notes for site administrators.', 'local-notes' ),
    ];
    return $modules;
} );

add_action( 'gv_suite_ready', static function ( $version ) {
    if ( ! \GVSuite\Core::enabled( 'local_notes' ) ) {
        return;
    }
    // Register this extension’s hooks here. Enqueue assets only where needed.
} );
```

`gv_suite_ready` runs during `init` at priority 5 after storage setup. The dashboard owns the switch. The extension owns its features, pages, permissions and data. Extensions are off initially. Slugs `forms` and `mail` are reserved.

## Register a provider

The following local example makes no network requests. An adapter must check its configuration locally in `available` and place each operation in `actions`. The form templates do not invoke adapters.

```php
add_filter( 'gv_suite_providers', static function ( $providers ) {
    $providers['local_sample'] = [
        'label'     => 'Local sample',
        'available' => static fn() => true,
        'actions'   => [
            'draft' => static function ( $input, $module ) {
                return trim( $input['description'] );
            },
        ],
    ];
    return $providers;
} );
```

An administrator can enable a module, then grant its individual provider actions under **Settings**. Access defaults to off. Revoke the grant before removing an adapter permanently. Saved permissions and module choices use stable slugs, so do not reuse another plugin's identifiers.

From an extension’s own capability-checked, nonce-verified admin handler, call `\GVSuite\AI::draft( 'local_notes', 'local_sample', $owner_description )`. This sends only a short description supplied by the owner. Show the returned text as an escaped preview for explicit approval. Check `is_wp_error()` before displaying it. For other operations call `\GVSuite\Connect::request( $module, $provider, $action, $input )`.

The dispatcher requires `manage_options`, an enabled registered module, a granted operation and an available provider. These are cooperative permissions among trusted WordPress plugins. They cannot sandbox PHP already running on the site. No remote provider is bundled. An external adapter must document its destination, data use and costs, enforce appropriate spending limits, verify consent and prevent unsafe retries. Never send enquiry content to an AI provider by default.

## Saved enquiries

`gv_suite_entry_saved` receives an integer entry ID and the form type after a successful insert, before mailing. Listeners should finish quickly and handle their own errors. Fetch customer data only where the user authorised the operation. Keep credentials, personal data and messages out of diagnostics. See [data handling](data.md).
