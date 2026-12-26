@extends('layouts.admin')
@section('title','Platform Configuration | ElevateHer360')

@section('content')
@php
    $logoPath = $settings->get('branding.logo_path');
    $faviconPath = $settings->get('branding.favicon_path');
    $logoUrl = $logoPath && \Illuminate\Support\Facades\Route::has('branding.asset')
        ? route('branding.asset', ['type' => 'logo', 'v' => md5((string) $logoPath)])
        : null;
    $faviconUrl = $faviconPath && \Illuminate\Support\Facades\Route::has('branding.asset')
        ? route('branding.asset', ['type' => 'favicon', 'v' => md5((string) $faviconPath)])
        : null;
    $activeConfigTab = session('platform_settings_tab', $errors->has('guides') || $errors->has('guides.*') ? 'guides' : (old('provider') || $errors->has('ai_toggle') || request()->filled('ai_provider') ? 'ai' : (old('mailer') ? 'email' : 'branding')));
@endphp

<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow">System Administration</span>
        <h1>Platform Configuration</h1>
        <p>Branding, appearance, email, login page guides, backups, storage and maintenance.</p>
    </div>
</div>

<style>
.eh-brand-assets{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:16px 0 20px}
.eh-brand-asset-card{border:1px solid #e6e6e8;border-radius:12px;padding:14px;background:#fff}
.eh-brand-asset-card h3{margin:0 0 4px;font-size:15px}
.eh-brand-asset-card p{margin:0 0 12px;color:#6b7077;font-size:13px}
.eh-brand-preview{min-height:118px;display:flex;align-items:center;justify-content:center;border:1px dashed #cfd1d5;border-radius:10px;background:#fafafb;overflow:hidden}
.eh-brand-preview img{display:block;max-width:100%;max-height:92px;object-fit:contain}
.eh-brand-preview--favicon img{width:48px;height:48px}
.eh-brand-preview-empty{color:#848990;font-size:13px;text-align:center;padding:20px}
.eh-brand-file-input{margin-top:12px}
.ai-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:16px}
.ai-test-result{font-size:.82rem;font-weight:600;color:#667085}
.ai-test-result.is-ok{color:#067647}
.ai-test-result.is-fail{color:#b42318}
@media(max-width:720px){.eh-brand-assets{grid-template-columns:1fr}}
</style>

<div class="appraisal-admin-kra-tabs">
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="branding">Branding & Theme</button>
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="backup">Backup & Storage</button>
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="maintenance">Maintenance</button>
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="email">Email</button>
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="files">File Attachments</button>
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="ai">AI Provider</button>
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="admissions">Admissions</button>
    <button class="appraisal-admin-kra-tab" type="button" data-config-tab="guides">Login Guides</button>
</div>

<section data-config-panel="branding">
<div class="admin-panel">
<form method="POST" enctype="multipart/form-data" action="{{ route('admin.platform-settings.branding') }}">
@csrf
@method('PUT')

<div class="eh-form-grid">
    <div><label>System Name</label><input name="system_name" value="{{ old('system_name',$settings->get('branding.system_name','ElevateHer360')) }}" placeholder="System name" required></div>
    <div><label>Short Name</label><input name="short_name" value="{{ old('short_name',$settings->get('branding.short_name','E360')) }}" placeholder="Short name"></div>
    <div><label>Primary Colour</label><input type="color" name="primary_color" value="{{ old('primary_color',$settings->get('branding.primary_color','#800000')) }}"></div>
    <div><label>Secondary Colour</label><input type="color" name="secondary_color" value="{{ old('secondary_color',$settings->get('branding.secondary_color','#ffffff')) }}"></div>
    <div><label>Accent Colour</label><input type="color" name="accent_color" value="{{ old('accent_color',$settings->get('branding.accent_color','#D4AF37')) }}"></div>
    <div><label>Font Family</label><input name="font_family" value="{{ old('font_family',$settings->get('branding.font_family','DM Sans')) }}" placeholder="e.g. DM Sans"></div>
    <div><label>Base Font Size</label><input type="number" min="12" max="22" name="font_size" value="{{ old('font_size',$settings->get('branding.font_size',16)) }}"></div>
</div>

<div class="eh-brand-assets">
    <div class="eh-brand-asset-card">
        <h3>Logo</h3>
        <p>The saved logo is used across the platform navigation.</p>
        <div class="eh-brand-preview" data-image-preview="logo">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="Current platform logo" data-preview-image>
            @else
                <span class="eh-brand-preview-empty" data-preview-empty>No logo uploaded yet.</span>
                <img src="" alt="Selected platform logo preview" data-preview-image hidden>
            @endif
        </div>
        <input class="eh-brand-file-input" type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.gif,image/png,image/jpeg,image/webp,image/gif" data-image-input="logo">
    </div>

    <div class="eh-brand-asset-card">
        <h3>Favicon</h3>
        <p>The favicon appears in browser tabs and bookmarks.</p>
        <div class="eh-brand-preview eh-brand-preview--favicon" data-image-preview="favicon">
            @if($faviconUrl)
                <img src="{{ $faviconUrl }}" alt="Current favicon" data-preview-image>
            @else
                <span class="eh-brand-preview-empty" data-preview-empty>No favicon uploaded yet.</span>
                <img src="" alt="Selected favicon preview" data-preview-image hidden>
            @endif
        </div>
        <input class="eh-brand-file-input" type="file" name="favicon" accept=".png,.ico,.jpg,.jpeg,.webp,image/png,image/x-icon,image/jpeg,image/webp" data-image-input="favicon">
    </div>
</div>

<button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save Branding</button>
</form>
</div>
</section>

<section data-config-panel="backup" hidden>
<div class="admin-panel">
<h2>Backup & Storage Configuration</h2>
<form method="POST" action="{{ route('admin.platform-settings.storage') }}">
@csrf
@method('PUT')
<div class="eh-form-grid">
    <div><label>Backup Destination</label><select name="backup_destination"><option value="local" @selected($settings->get('backup.destination','local')==='local')>Local server</option><option value="google" @selected($settings->get('backup.destination')==='google')>Google storage</option></select></div>
    <div><label>Retention Days</label><input type="number" name="retention_days" min="1" max="3650" value="{{ $settings->get('backup.retention_days',30) }}"></div>
    <div><label>Google Project ID</label><input name="google_project_id" value="{{ $settings->get('backup.google_project_id') }}" placeholder="Google project ID"></div>
    <div><label>Google Bucket</label><input name="google_bucket" value="{{ $settings->get('backup.google_bucket') }}" placeholder="Bucket name"></div>
    <div class="full"><label>Google Service Account JSON</label><textarea name="google_credentials_json" placeholder="Paste new credentials JSON only when changing credentials"></textarea></div>
</div>
<button class="btn btn-primary">Save Storage Configuration</button>
</form>
</div>

<div class="admin-panel">
<div class="admin-panel-head">
    <div><h2>Backup History</h2><p>Google configuration is stored encrypted; cloud upload requires the server adapter.</p></div>
    <form method="POST" action="{{ route('admin.platform-settings.backup-now') }}">@csrf<button class="btn btn-primary"><i class="fas fa-database"></i> Backup Now</button></form>
</div>
<div class="admin-table-wrap">
<table class="admin-table">
<thead><tr><th>Date</th><th>Destination</th><th>File</th><th>Size</th><th>Status</th></tr></thead>
<tbody>
@forelse($backups as $backup)
<tr>
    <td>{{ $backup->created_at?->format('d M Y H:i') }}</td>
    <td>{{ ucfirst($backup->destination) }}</td>
    <td>{{ $backup->filename }}</td>
    <td>{{ $backup->size_bytes ? number_format($backup->size_bytes/1024/1024,2).' MB' : '-' }}</td>
    <td>{{ ucfirst($backup->status) }}</td>
</tr>
@empty
<tr><td colspan="5">No backup records.</td></tr>
@endforelse
</tbody>
</table>
</div>
</div>
</section>

<section data-config-panel="maintenance" hidden>
<div class="admin-panel">
<form method="POST" action="{{ route('admin.platform-settings.maintenance') }}">
@csrf
@method('PUT')
<label><input type="checkbox" name="enabled" value="1" @checked($settings->get('maintenance.enabled',false))> Enable Maintenance Mode</label>
<label>Title</label><input name="title" value="{{ $settings->get('maintenance.title','Scheduled Maintenance') }}" placeholder="Maintenance title">
<label>Message</label><textarea name="message" placeholder="Maintenance message">{{ $settings->get('maintenance.message') }}</textarea>
<label>Expected Return</label><input type="datetime-local" name="return_at" value="{{ $settings->get('maintenance.return_at') }}">
<button class="btn btn-primary">Save Maintenance Settings</button>
</form>
</div>
</section>

<section data-config-panel="email" hidden>
<div class="admin-panel">
<h2>Outgoing email</h2>
<p>Every platform email (verification, password resets, notifications, recruitment) is sent with these settings. Saved settings override the MAIL_ values in the server's .env file. The password is stored encrypted and is never displayed.</p>
@if($mail['mailer'] === 'log')
    <div class="alert alert-danger" role="alert"><strong>Emails are not being delivered.</strong> The mailer is set to "Log only", so messages are written to the server log instead of being sent. Enter your SMTP details below and send a test email.</div>
@elseif(str_ends_with(strtolower((string) $mail['from_address']), '@example.com'))
    <div class="alert alert-danger" role="alert">The From address is still the placeholder <strong>{{ $mail['from_address'] }}</strong>. Mail servers reject or spam-folder these messages. Use a real address on your domain.</div>
@endif
<p class="admin-cell-hint">Currently using: <strong>{{ \App\Services\MailSettingsService::MAILERS[$mail['mailer']] ?? $mail['mailer'] }}</strong>{{ $mail['mailer'] === 'smtp' ? ' ('.$mail['host'].':'.$mail['port'].')' : '' }}, configured in {{ $mail['source'] === 'settings' ? 'these settings' : 'the .env file' }}.
@if($mail['last_test_at'])
    Last test {{ \Illuminate\Support\Carbon::parse($mail['last_test_at'])->format('d M Y H:i') }}: <span class="ai-test-result {{ $mail['last_test_ok'] ? 'is-ok' : 'is-fail' }}">{{ $mail['last_test_ok'] ? 'sent' : 'failed' }}</span>@if(! $mail['last_test_ok']) <small>({{ \Illuminate\Support\Str::limit($mail['last_test_message'], 200) }})</small>@endif
@endif
</p>
@if($errors->hasAny(['mailer','host','port','encryption','username','password','from_address','from_name']))<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('admin.platform-settings.mail') }}" data-mail-form>
@csrf
@method('PUT')
<x-form-tabs id="mail-settings-tabs" label="Email settings" :tabs="[
    'delivery' => ['label' => 'Delivery', 'icon' => 'fa-server', 'fields' => ['mailer', 'host', 'port', 'encryption', 'username', 'password', 'verify_peer', 'clear_password']],
    'sender' => ['label' => 'Sender', 'icon' => 'fa-at', 'fields' => ['from_address', 'from_name']],
    'test' => ['label' => 'Test Email', 'icon' => 'fa-paper-plane', 'fields' => ['test_recipient']],
]">
<x-form-tab name="delivery">
<div class="eh-form-grid">
    <div><label>Delivery method</label>
        <select name="mailer" data-mail-mailer>
            @foreach(\App\Services\MailSettingsService::MAILERS as $value => $label)<option value="{{ $value }}" @selected(old('mailer', $mail['mailer']) === $value)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div data-mail-smtp><label>SMTP host</label><input name="host" value="{{ old('host', $mail['host']) }}" placeholder="e.g. mail.yourdomain.org or smtp.gmail.com" maxlength="190"></div>
    <div data-mail-smtp><label>Port</label><input type="number" name="port" min="1" max="65535" value="{{ old('port', $mail['port']) }}" data-mail-port></div>
    <div data-mail-smtp><label>Encryption</label>
        <select name="encryption" data-mail-encryption>
            @foreach(\App\Services\MailSettingsService::ENCRYPTIONS as $value => $label)<option value="{{ $value }}" @selected(old('encryption', $mail['encryption']) === $value)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div data-mail-smtp><label>Username</label><input name="username" value="{{ old('username', $mail['username']) }}" autocomplete="off" placeholder="Usually the full email address" maxlength="190"></div>
    <div data-mail-smtp><label>Password <span class="admin-cell-hint">{{ $mail['has_password'] ? '(configured - leave blank to keep)' : '(not configured)' }}</span></label><input type="password" name="password" value="" autocomplete="new-password" maxlength="500"></div>
    <div class="full" data-mail-smtp>
        <label><input type="hidden" name="verify_peer" value="0"><input type="checkbox" name="verify_peer" value="1" @checked(old('verify_peer', $mail['verify_peer']))> Verify the server certificate (untick only if your host uses a self-signed certificate)</label>
        @if($mail['has_password'])<label><input type="checkbox" name="clear_password" value="1"> Remove the saved password</label>@endif
    </div>
</div>
</x-form-tab>

<x-form-tab name="sender">
<div class="eh-form-grid">
    <div><label>From address</label><input type="email" name="from_address" value="{{ old('from_address', $mail['from_address']) }}" required maxlength="190" placeholder="noreply@yourdomain.org"></div>
    <div><label>From name</label><input name="from_name" value="{{ old('from_name', $mail['from_name']) }}" maxlength="120" placeholder="ElevateHer360"></div>
</div>
</x-form-tab>

<x-form-tab name="test">
<div class="admin-panel" style="margin-top:16px;background:#fafafb">
    <h3 style="margin-top:0">Send a test email</h3>
    <p class="admin-cell-hint">Sends a real email using the values in this form, before or after saving, and shows the server's reply if it fails.</p>
    <div class="eh-form-grid">
        <div><label>Send test to</label><input type="email" name="test_recipient" value="{{ auth()->user()->email }}" maxlength="190" data-mail-recipient></div>
    </div>
    <div class="ai-actions">
        <button type="button" class="btn btn-outline" data-mail-test><i class="fas fa-paper-plane"></i> Send test email</button>
        <span class="ai-test-result" data-mail-test-result role="status"></span>
    </div>
</div>
</x-form-tab>
</x-form-tabs>

<button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save email settings</button>
</form>
<p class="admin-cell-hint" style="margin-top:12px">Common settings: Gmail / Google Workspace - smtp.gmail.com, 587, STARTTLS, app password. Microsoft 365 - smtp.office365.com, 587, STARTTLS. cPanel hosting - mail.yourdomain, 465, SSL/TLS, the mailbox's full address and password.</p>
</div>
</section>

<section data-config-panel="files" hidden>
@php($fp = \App\Support\FilePickers::settings())
<div class="admin-panel">
<h2>Attach files from</h2>
<p>Every file upload in the platform offers <strong>This device</strong>, and staff also get <strong>Document libraries</strong>. Add the IDs below to also offer <strong>OneDrive</strong> and <strong>Google Drive</strong> on every upload, and add a client secret to let staff <strong>sign in with Microsoft or Google</strong>. Leave a section empty to hide that option.</p>
@if($errors->hasAny(['onedrive_client_id','google_client_id','google_api_key','google_app_id']))<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('admin.platform-settings.file-pickers') }}">
@csrf
@method('PUT')
<h3 style="margin:18px 0 6px">OneDrive / SharePoint <span class="status-chip {{ \App\Support\FilePickers::oneDriveEnabled() ? 'active' : 'inactive' }}">{{ \App\Support\FilePickers::oneDriveEnabled() ? 'On' : 'Off' }}</span></h3>
<div class="eh-form-grid">
    <div class="full"><label for="fp-onedrive">Application (client) ID</label><input id="fp-onedrive" name="onedrive_client_id" value="{{ old('onedrive_client_id', $fp['onedrive_client_id']) }}" placeholder="e.g. 3f2504e0-4f89-11d3-9a0c-0305e82c3301" maxlength="190"></div>
</div>
<div class="eh-form-grid" style="margin-top:10px">
    <div><label for="fp-mssecret">Client secret (for "Sign in with Microsoft")</label><input id="fp-mssecret" type="password" name="microsoft_client_secret" autocomplete="new-password" maxlength="255" placeholder="{{ \App\Support\FilePickers::secret('microsoft_client_secret') !== '' ? 'Saved - leave blank to keep' : 'Not set' }}">
        @if(\App\Support\FilePickers::secret('microsoft_client_secret') !== '')<label style="font-weight:400"><input type="checkbox" name="remove_secrets[]" value="microsoft_client_secret"> Remove saved secret</label>@endif</div>
    <div><label for="fp-tenant">Directory (tenant) ID or domain</label><input id="fp-tenant" name="microsoft_tenant" value="{{ old('microsoft_tenant', $fp['microsoft_tenant']) }}" maxlength="190" placeholder="e.g. witu.org - blank allows any Microsoft account"></div>
</div>
<p class="admin-cell-hint">In the Microsoft Entra admin centre, register an app (any organisational directory and personal Microsoft accounts), add a <em>Single-page application</em> platform with redirect URI <code>{{ route('file-pickers.onedrive-callback') }}</code>, and grant the delegated Microsoft Graph permission <code>Files.Read.All</code>. Paste the Application (client) ID here.<br><strong>Sign in with Microsoft:</strong> in the same app add a <em>Web</em> platform with redirect URI <code>{{ route('auth.cloud.callback', 'microsoft') }}</code>, create a client secret under <em>Certificates &amp; secrets</em> and paste it above. Enter your directory (tenant) ID or domain so only your organisation's accounts can sign in; staff are matched by their work email (user principal name).</p>

<h3 style="margin:18px 0 6px">Google Drive <span class="status-chip {{ \App\Support\FilePickers::googleEnabled() ? 'active' : 'inactive' }}">{{ \App\Support\FilePickers::googleEnabled() ? 'On' : 'Off' }}</span></h3>
<div class="eh-form-grid">
    <div class="full"><label for="fp-gclient">OAuth client ID</label><input id="fp-gclient" name="google_client_id" value="{{ old('google_client_id', $fp['google_client_id']) }}" placeholder="1234567890-abc.apps.googleusercontent.com" maxlength="255"></div>
    <div><label for="fp-gkey">API key</label><input id="fp-gkey" name="google_api_key" value="{{ old('google_api_key', $fp['google_api_key']) }}" maxlength="190"></div>
    <div><label for="fp-gsecret">Client secret (for "Sign in with Google")</label><input id="fp-gsecret" type="password" name="google_client_secret" autocomplete="new-password" maxlength="255" placeholder="{{ \App\Support\FilePickers::secret('google_client_secret') !== '' ? 'Saved - leave blank to keep' : 'Not set' }}">
        @if(\App\Support\FilePickers::secret('google_client_secret') !== '')<label style="font-weight:400"><input type="checkbox" name="remove_secrets[]" value="google_client_secret"> Remove saved secret</label>@endif</div>
    <div><label for="fp-gapp">Project number (App ID)</label><input id="fp-gapp" name="google_app_id" value="{{ old('google_app_id', $fp['google_app_id']) }}" inputmode="numeric" maxlength="40"></div>
</div>
<p class="admin-cell-hint">In Google Cloud Console, enable the <em>Google Picker API</em> and <em>Google Drive API</em>, create an OAuth client ID (Web application, authorised JavaScript origin <code>{{ rtrim(url('/'), '/') }}</code>) and an API key restricted to the Picker API and this site. The project number is on the project dashboard. The scope used is <code>drive.file</code>, so the platform only sees files the user picks.<br><strong>Sign in with Google:</strong> on the same OAuth client add the authorised redirect URI <code>{{ route('auth.cloud.callback', 'google') }}</code> and paste the client secret above. For Google Workspace, set the OAuth consent screen to <em>Internal</em> so only your organisation's accounts can use it.</p>
<p class="admin-cell-hint">With sign-in on, the staff login page shows <em>Sign in with Microsoft / Google</em>. It signs in the existing staff account with the same email; it never creates accounts. The pickers also pre-select that account.</p>

<button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save file attachment settings</button>
</form>
</div>
</section>

<section data-config-panel="ai" hidden><div class="admin-panel">
<h2>System-wide AI Provider</h2><p>The active provider is used for resume and cover-letter parsing, writing, tailoring, ATS reviews and other system AI requests. Pick any supported provider or use a custom endpoint for any other OpenAI/Anthropic-compatible API. Keys are stored encrypted and are never displayed.</p>
@php($aiProviders = \App\Services\AiProviderRegistry::PROVIDERS)
@php($activeProvider = old('provider', $aiConfig->provider ?? 'openai'))

@php($aiSaved = $aiIntegrations->filter(fn ($i) => str_starts_with((string) $i->feature, 'system_ai'))->keyBy('provider')->map(fn ($i) => [
    'model' => $i->model, 'endpoint' => $i->endpoint, 'has_key' => (bool) $i->encrypted_api_key, 'enabled' => (bool) $i->enabled,
    'daily_limit' => data_get($i->settings, 'daily_limit', 1000), 'user_daily_limit' => data_get($i->settings, 'user_daily_limit', 20), 'temperature' => data_get($i->settings, 'temperature'),
]))
<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin:18px 0 8px;flex-wrap:wrap">
    <h3 style="margin:0">Saved AI providers</h3>
    <button type="button" class="btn btn-primary btn-sm" data-modal-open="aiProviderModal" data-ai-edit=""><i class="fas fa-plus"></i> Add provider</button>
</div>
@error('ai_toggle')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
<div class="admin-table-wrap">
<table class="admin-table" id="aiProvidersTable">
<thead><tr><th>Provider</th><th>Model</th><th>API key</th><th>Last updated</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($aiIntegrations as $integration)
@php($meta = \App\Services\AiProviderRegistry::resolve((string) $integration->provider))
<tr>
    <td><strong>{{ $meta['label'] }}</strong>@if($integration->endpoint)<small class="admin-cell-hint">{{ $integration->endpoint }}</small>@endif</td>
    <td>{{ $integration->model ?: '-' }}</td>
    <td>{{ $integration->encrypted_api_key ? 'Configured' : 'Missing' }}</td>
    <td>{{ optional($integration->updated_at)->format('d M Y H:i') }}</td>
    <td><span class="status-chip {{ $integration->enabled ? 'active' : 'inactive' }}">{{ $integration->enabled ? 'Active' : 'Disabled' }}</span></td>
    <td class="table-actions"><div class="action-group">
        <form method="POST" action="{{ route('admin.platform-settings.ai-toggle', $integration) }}">@csrf @method('PATCH')
            <button class="btn btn-sm {{ $integration->enabled ? 'btn-outline' : 'btn-primary' }}">
                <i class="fas {{ $integration->enabled ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i> {{ $integration->enabled ? 'Disable' : 'Enable' }}
            </button>
        </form>
        <button type="button" class="btn btn-outline btn-sm" data-modal-open="aiProviderModal" data-ai-edit="{{ $integration->provider }}"><i class="fas fa-pen"></i> Edit</button>
    </div></td>
</tr>
@empty
<tr><td colspan="6"><div class="admin-empty">No AI providers saved yet. Add one with the form below.</div></td></tr>
@endforelse
</tbody>
</table>
</div>
<p class="admin-cell-hint" style="margin:6px 0 18px">Only one provider can be active at a time. Enabling a provider disables the others; each keeps its own saved key and model.</p>
@if($aiRecentIssues->isNotEmpty())
<h3 style="margin:18px 0 8px">Recent AI problems</h3>
<p class="admin-cell-hint" style="margin:0 0 8px">When a request fails, participants see offline guidance instead of an AI answer. The reason is recorded here.</p>
<div class="admin-table-wrap">
<table class="admin-table">
<thead><tr><th>When</th><th>Feature</th><th>Provider / model</th><th>Status</th><th>Reason</th></tr></thead>
<tbody>
@foreach($aiRecentIssues as $issue)
<tr>
    <td>{{ optional($issue->created_at)->format('d M Y H:i') }}</td>
    <td>{{ ucfirst(str_replace('_', ' ', $issue->feature)) }}</td>
    <td>{{ $issue->provider }}<small class="admin-cell-hint">{{ $issue->model }}</small></td>
    <td><span class="status-chip {{ $issue->status === 'limited' ? 'pending' : 'inactive' }}">{{ ucfirst($issue->status) }}</span></td>
    <td>{{ data_get($issue->metadata, 'error', $issue->error_code ?: '-') }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@endif

@php($aiReopen = $errors->hasAny(['provider', 'model', 'endpoint', 'api_key', 'daily_limit', 'user_daily_limit', 'temperature']) || request()->filled('ai_provider'))
<div class="eh-modal" id="aiProviderModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="aiProviderModalTitle" @if($aiReopen) data-modal-autoopen @endif>
<div class="eh-modal-dialog">
<form method="POST" action="{{ route('admin.platform-settings.ai') }}" data-ai-form>@csrf @method('PUT')
<div class="eh-modal-header">
    <div><h2 id="aiProviderModalTitle" data-ai-modal-title>{{ $aiConfig->exists ? 'Edit '.\App\Services\AiProviderRegistry::resolve((string) $aiConfig->provider)['label'] : 'Add AI provider' }}</h2><p>Keys are stored encrypted and are never displayed.</p></div>
    <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
</div>
<div class="eh-modal-body">
@if($aiReopen && $errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="eh-form-grid">
<div><label>Provider</label>
    <select name="provider" data-ai-provider>
        @foreach($aiProviders as $value=>$meta)<option value="{{ $value }}" data-endpoint="{{ $meta['endpoint'] ?? '' }}" data-required="{{ ($meta['endpoint_required'] ?? false) ? '1' : '0' }}" @selected($activeProvider === $value)>{{ $meta['label'] }}</option>@endforeach
    </select>
</div>
<div><label>Model ID</label><input name="model" list="ai-model-options" value="{{ old('model', $aiConfig->model) }}" required maxlength="190" placeholder="Select or type a model ID">
    <datalist id="ai-model-options">
        @foreach($aiProviders as $meta)
            @foreach($meta['models'] as $m)<option value="{{ $m }}"></option>
            @endforeach
        @endforeach
    </datalist>
</div>
<div class="full"><label>API endpoint <span data-ai-endpoint-label></span></label><input type="url" name="endpoint" data-ai-endpoint value="{{ old('endpoint', $aiConfig->endpoint) }}" maxlength="255" placeholder="https://..."></div>
<div class="full"><label>API key <span data-ai-key-label>{{ $aiConfig->apiKey() ? '(configured - leave blank to retain)' : '(not configured)' }}</span></label><input type="password" name="api_key" value="" autocomplete="new-password" maxlength="1000"></div>
<div><label>Daily system request limit</label><input type="number" min="1" max="100000" name="daily_limit" value="{{ old('daily_limit', data_get($aiConfig->settings, 'daily_limit', 1000)) }}"></div>
<div><label>Daily request limit per user</label><input type="number" min="1" max="1000" name="user_daily_limit" value="{{ old('user_daily_limit', data_get($aiConfig->settings, 'user_daily_limit', 20)) }}"></div>
<div><label>Temperature (optional, if supported by the model)</label><input type="number" min="0" max="2" step="0.1" name="temperature" value="{{ old('temperature', data_get($aiConfig->settings, 'temperature')) }}"></div>
</div><label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $aiConfig->enabled))> Make this the active AI provider (disables the others)</label>
<div class="ai-test-result" data-ai-test-result role="status" style="margin-top:10px"></div>
</div>
<div class="eh-modal-footer">
    <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
    <button type="button" class="btn btn-outline" data-ai-test><i class="fas fa-plug"></i> Test connection</button>
    <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save provider</button>
</div>
</form>
</div>
</div>
</div></section>
<section data-config-panel="admissions" hidden>
<div class="admin-panel">
<h2>Entry assessment</h2>
<p>Choose the platform entry assessment. When enabled, participants must pass it before they can select a mentor or apply for jobs.</p>
<form method="POST" action="{{ route('admin.platform-settings.admissions') }}">
@csrf
@method('PUT')
<div class="eh-form-grid">
    <div class="full">
        <label>Entry assessment</label>
        <select name="entry_assessment_id">
            <option value="">None - mentorship and jobs are open</option>
            @foreach($assessments as $assessment)
                <option value="{{ $assessment->id }}" @selected((int) old('entry_assessment_id', $entryAssessmentId) === (int) $assessment->id)>{{ $assessment->title }}</option>
            @endforeach
        </select>
    </div>
    <div><label><input type="checkbox" name="mentorship_requires_assessment" value="1" @checked(old('mentorship_requires_assessment', $settings->get('admissions.mentorship_requires_assessment', false)))> Require for mentorship</label></div>
    <div><label><input type="checkbox" name="jobs_require_assessment" value="1" @checked(old('jobs_require_assessment', $settings->get('admissions.jobs_require_assessment', false)))> Require for job applications</label></div>
</div>
<button class="btn btn-primary">Save admissions</button>
</form>
</div>
</section>
@include('admin.settings._login-guides')
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const tabs=[...document.querySelectorAll('[data-config-tab]')];
    const panels=[...document.querySelectorAll('[data-config-panel]')];
    const requestedTab=@json($activeConfigTab);

    const activate=(name)=>{
        const selected=tabs.some((tab)=>tab.dataset.configTab===name)?name:'branding';
        tabs.forEach((tab)=>tab.classList.toggle('active',tab.dataset.configTab===selected));
        panels.forEach((panel)=>panel.hidden=panel.dataset.configPanel!==selected);
    };

    activate(requestedTab);
    tabs.forEach((tab)=>tab.addEventListener('click',()=>activate(tab.dataset.configTab)));

    const providerSelect=document.querySelector('[data-ai-provider]');
    const endpointInput=document.querySelector('[data-ai-endpoint]');
    const endpointLabel=document.querySelector('[data-ai-endpoint-label]');
    const syncProvider=()=>{
        if(!providerSelect)return;
        const option=providerSelect.options[providerSelect.selectedIndex];
        const def=option?.dataset.endpoint||'';
        const required=option?.dataset.required==='1';
        if(endpointInput){ endpointInput.required=required; endpointInput.placeholder=def||'https://...'; }
        if(endpointLabel){ endpointLabel.textContent=required?'(required)':'(optional)'; }
    };
    if(providerSelect){ providerSelect.addEventListener('change',syncProvider); syncProvider(); }
    // Each provider has its own saved settings; fill the modal form from them on Add/Edit and provider change.
    const aiSaved=@json($aiSaved);
    const aiLabels=@json(collect($aiProviders)->map(fn ($p) => $p['label']));
    const aiForm=document.querySelector('[data-ai-form]');
    const fillAiForm=(provider)=>{
        if(!aiForm||!providerSelect)return;
        const saved=aiSaved[provider]||null;
        providerSelect.value=provider;
        aiForm.querySelector('[name="model"]').value=saved?.model||'';
        aiForm.querySelector('[name="endpoint"]').value=saved?.endpoint||'';
        aiForm.querySelector('[name="api_key"]').value='';
        aiForm.querySelector('[name="daily_limit"]').value=saved?.daily_limit??1000;
        aiForm.querySelector('[name="user_daily_limit"]').value=saved?.user_daily_limit??20;
        aiForm.querySelector('[name="temperature"]').value=saved?.temperature??'';
        aiForm.querySelector('[name="enabled"]').checked=saved ? !!saved.enabled : true;
        const keyLabel=aiForm.querySelector('[data-ai-key-label]');
        if(keyLabel)keyLabel.textContent=saved?.has_key?'(configured - leave blank to retain)':'(not configured)';
        const title=document.querySelector('[data-ai-modal-title]');
        if(title)title.textContent=(saved?'Edit ':'Add ')+(aiLabels[provider]||'AI provider');
        if(testResult){testResult.textContent='';testResult.className='ai-test-result';}
        syncProvider();
    };
    document.querySelectorAll('[data-ai-edit]').forEach((button)=>{
        button.addEventListener('click',()=>{
            // "Add" starts with the first provider that has not been saved yet.
            const provider=button.dataset.aiEdit||Object.keys(aiLabels).find((key)=>!aiSaved[key])||'openai';
            fillAiForm(provider);
        });
    });
    providerSelect?.addEventListener('change',()=>fillAiForm(providerSelect.value));

    const testBtn=document.querySelector('[data-ai-test]');
    const testResult=document.querySelector('[data-ai-test-result]');
    if(testBtn){
        testBtn.addEventListener('click',async()=>{
            const form=testBtn.closest('form');
            const data=new FormData(form);
            data.delete('_method');
            const token=form.querySelector('input[name="_token"]')?.value;
            testResult.className='ai-test-result';
            window.ehAiThinking(testResult,{label:'Asking the AI provider'});
            testBtn.disabled=true;
            try{
                const res=await fetch(@json(route('admin.platform-settings.ai-test')),{
                    method:'POST',
                    headers:{'X-CSRF-TOKEN':token||'','Accept':'application/json'},
                    body:data
                });
                const json=await res.json();
                testResult.textContent=json.message||'Unknown response.';
                testResult.className='ai-test-result '+(json.ok?'is-ok':'is-fail');
            }catch(err){
                testResult.textContent='Could not reach the server.';
                testResult.className='ai-test-result is-fail';
            }finally{
                testBtn.disabled=false;
            }
        });
    }

    const mailForm=document.querySelector('[data-mail-form]');
    if(mailForm){
        const mailer=mailForm.querySelector('[data-mail-mailer]');
        const syncMailer=()=>mailForm.querySelectorAll('[data-mail-smtp]').forEach((el)=>{el.style.display=mailer.value==='smtp'?'':'none';});
        mailer.addEventListener('change',syncMailer); syncMailer();
        const port=mailForm.querySelector('[data-mail-port]');
        const enc=mailForm.querySelector('[data-mail-encryption]');
        port.addEventListener('change',()=>{ if(port.value==='465')enc.value='ssl'; else if(port.value==='587')enc.value='tls'; });
        const mailTest=mailForm.querySelector('[data-mail-test]');
        const mailResult=mailForm.querySelector('[data-mail-test-result]');
        mailTest.addEventListener('click',async()=>{
            const data=new FormData(mailForm);
            data.delete('_method');
            mailResult.className='ai-test-result';
            mailResult.textContent='Sending… this can take up to 20 seconds.';
            mailTest.disabled=true;
            try{
                const res=await fetch(@json(route('admin.platform-settings.mail-test')),{method:'POST',headers:{'X-CSRF-TOKEN':data.get('_token')||'','Accept':'application/json'},body:data});
                const json=await res.json().catch(()=>({}));
                mailResult.textContent=json.message||('The server returned an error ('+res.status+').');
                mailResult.className='ai-test-result '+(json.ok?'is-ok':'is-fail');
            }catch(err){
                mailResult.textContent='Could not reach the server.';
                mailResult.className='ai-test-result is-fail';
            }finally{
                mailTest.disabled=false;
            }
        });
    }

    document.querySelectorAll('[data-image-input]').forEach((input)=>{
        input.addEventListener('change',()=>{
            const file=input.files?.[0];
            if(!file)return;
            const preview=document.querySelector(`[data-image-preview="${input.dataset.imageInput}"]`);
            const image=preview?.querySelector('[data-preview-image]');
            const empty=preview?.querySelector('[data-preview-empty]');
            if(!image)return;
            const reader=new FileReader();
            reader.addEventListener('load',()=>{
                image.src=reader.result;
                image.hidden=false;
                if(empty)empty.hidden=true;
            });
            reader.readAsDataURL(file);
        });
    });
});
</script>
@endsection
