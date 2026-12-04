<?php
declare(strict_types=1);
namespace ReGen;

final class WorkspaceShell
{
    private const ICONS = [
        'mochi'=>'<path d="M5 9.5C5 6 8 4 12 4s7 2 7 5.5V13a6 6 0 0 1-6 6h-1.5L7 21v-2.6A6 6 0 0 1 5 13Z"/><path d="M9.5 11.5h.01M14.5 11.5h.01M10 14.5c1.2.9 2.8.9 4 0"/>',
        'resume'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'letters'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>',
        'support'=>'<path d="M21 11a8 8 0 0 1-8 8H7l-4 3V6a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3z"/><path d="M7 8h10M7 12h6"/>',
        'notifications'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'account'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'feedback'=>'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
        'logout'=>'<path d="M10 17l5-5-5-5M15 12H3M21 3v18"/>',
        'store'=>'<path d="M4 10v10h16V10M3 10l2-6h14l2 6M3 10c0 3 5 3 6 0 1 3 5 3 6 0 1 3 6 3 6 0M10 20v-5h4v5"/>',
        'coin'=>'<circle cx="12" cy="12" r="9"/><path d="M9 16V8m0 5 6-5m-4 4 4 4"/>',
        'back'=>'<path d="M20 12H4m7-7-7 7 7 7"/>',
        'next'=>'<path d="M4 12h16m-7-7 7 7-7 7"/>',
        'sections'=>'<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
        'edit'=>'<path d="m16 3 5 5-12 12H4v-5zM14 5l5 5"/>',
        'eye'=>'<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="3"/>',
        'save'=>'<path d="M4 4h13l3 3v13H4zM8 4v5h8V4m-8 16v-6h8v6"/>',
        'check'=>'<path d="m5 12 4 4 10-10"/>',
        'download'=>'<path d="M12 3v12m-5-5 5 5 5-5M5 17v4h14v-4"/>',
        'add'=>'<path d="M12 5v14M5 12h14"/>',
        'close'=>'<path d="m6 6 12 12M6 18 18 6"/>',
        'retry'=>'<path d="M20 6v5h-5m4 0a7 7 0 1 0 1 5"/>',
        'trash'=>'<path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m5 4v6m4-6v6"/>',
        'minus'=>'<path d="M5 12h14"/>',
        'expand'=>'<path d="M8 4H4v4m12-4h4v4m0 8v4h-4m-8 0H4v-4"/>',
        'focus'=>'<path d="M8 4H4v4m12-4h4v4M4 16v4h4m12-4v4h-4M9 9h6m-6 3h6m-6 3h4"/>',
        'templates'=>'<rect x="3" y="4" width="7" height="7" rx="1"/><rect x="14" y="4" width="7" height="7" rx="1"/><rect x="3" y="15" width="7" height="5" rx="1"/><rect x="14" y="15" width="7" height="5" rx="1"/>',
        'search'=>'<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 5 5"/>',
        'folder'=>'<path d="M3 8V6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8Zm0 2h18"/>',
        'library'=>'<rect x="7" y="3" width="13" height="15" rx="2"/><path d="M4 7v12a2 2 0 0 0 2 2h10m-6-13h7m-7 4h5"/>',
        'sparkles'=>'<path d="M10 3l1.8 5.2L17 10l-5.2 1.8L10 17l-1.8-5.2L3 10l5.2-1.8L10 3Zm8 10 1 3 3 1-3 1-1 3-1-3-3-1 3-1 1-3Z"/>',
        'design'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18m-12 0v11"/>',
        'payments'=>'<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Zm3 5h6m-6 4h6m-6 4h3"/>',
        'home'=>'<path d="m3 10 9-7 9 7v10H3z"/><path d="M9 20v-6h6v6"/>',
        'target'=>'<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><path d="m12 12 8-8"/>',
        'bookmark'=>'<path d="M6 4h12v17l-6-4-6 4z"/>',
        'briefcase'=>'<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V4h6v3M3 12h18"/>',
        'conversation'=>'<path d="M20 5H4v11h5l3 4 3-4h5V5ZM8 10h8m-8 3h5"/>',
        'settings'=>'<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="8" cy="6" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="10" cy="18" r="2"/>',
        'more'=>'<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'play'=>'<path d="m8 5 11 7-11 7z"/>',
        'shuffle'=>'<path d="M3 7h3c4 0 8 10 12 10h3m-4-4 4 4-4 4M3 17h3c1.2 0 2.3-.8 3.5-2m5-6c1.2-1.2 2.3-2 3.5-2h3m-4-4 4 4-4 4"/>',
        'sound'=>'<path d="M3 9v6h4l5 4V5L7 9H3Zm13 0a4 4 0 0 1 0 6m3-9a8 8 0 0 1 0 12"/>',
        'mute'=>'<path d="M3 9v6h4l5 4V5L7 9H3Zm13 1 5 5m0-5-5 5"/>',
        'sidebar'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16m7-11-3 3 3 3"/>',
        'chevrons'=>'<path d="m8 9 4-4 4 4m0 6-4 4-4-4"/>',
        'chevron'=>'<path d="m9 6 6 6-6 6"/>',
        'globe'=>'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18"/>',
        'usage'=>'<path d="M4 20V10m6 10V4m6 16v-7m4 7H2"/>',
        'theme'=>'<circle cx="12" cy="12" r="9"/><path d="M12 3v18a9 9 0 0 0 0-18Z" fill="currentColor" stroke="none"/>',
        'plans'=>'<path d="m12 3 2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L3.5 9.2l5.9-.9z"/>',
    ];

    private const SELECTED_TAB_ICONS = [
        'home'=>'<path d="M3 10.5 11.4 3a1 1 0 0 1 1.2 0l8.4 7.5V19a2 2 0 0 1-2 2h-4v-6.5H9V21H5a2 2 0 0 1-2-2z"/>',
        'resume'=>'<path fill-rule="evenodd" d="M6 2.5h12a2.5 2.5 0 0 1 2.5 2.5v14a2.5 2.5 0 0 1-2.5 2.5H6A2.5 2.5 0 0 1 3.5 19V5A2.5 2.5 0 0 1 6 2.5Zm1.5 5v1.6h9V7.5Zm0 4v1.6h9v-1.6Zm0 4v1.6h6v-1.6Z"/>',
        'letters'=>'<path d="M2.5 8v9.5A2.5 2.5 0 0 0 5 20h14a2.5 2.5 0 0 0 2.5-2.5V8L12 14.5 2.5 8ZM3 6.4l9 6.1 9-6.1A2.5 2.5 0 0 0 19 5H5A2.5 2.5 0 0 0 3 6.4Z"/>',
        'store'=>'<path d="M5 4h14l2.5 5.5H2.5L5 4Zm-2.5 7H21.5a2.8 2.8 0 0 1-3 2.5 3 3 0 0 1-3-1.5 4 4 0 0 1-7 0 3 3 0 0 1-3 1.5A2.8 2.8 0 0 1 2.5 11ZM5 15h4v5H5Zm10 0h4v5h-4ZM9 20h6v1H9Z"/>',
        'account'=>'<path d="M12 3.5a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9Zm0 10.5c4.7 0 8.5 3.1 8.5 7a.8.8 0 0 1-.8.8H4.3a.8.8 0 0 1-.8-.8c0-3.9 3.8-7 8.5-7Z"/>',
    ];

    public static function icon(string $name): string
    {
        return '<svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true">'.self::ICONS[$name].'</svg>';
    }

    public static function header(string $file): string
    {
        $active = Navigation::workspaceActive($file);
        $bell = '<a class="workspace-notification-bell" href="/notifications" aria-label="' . InterfaceText::html('nav.notifications')
            . '"' . ($active === 'notifications' ? ' aria-current="page"' : '') . '>' . self::icon('notifications')
            . '<span class="workspace-notification-count" data-notification-count hidden></span></a>';
        // The header carries identity (logo) and attention (Mochi, notifications) only.
        // Account, plan, usage and language live in the sidebar account row or the mobile "You" sheet.
        return self::sidebar($active) . '<header class="topbar workspace-header">' . self::brand()
            . '<div class="topbar-spacer"></div>'
            . '<div class="workspace-tools"><div class="workspace-toolbar" role="group" aria-label="' . InterfaceText::html('nav.workspaceTools') . '">'
            . self::mochiHeaderControls(false, $active !== 'mochi') . $bell . '</div></div></header>';
    }

    /** Commands shared by the desktop account menu and the mobile account sheet. */
    private static function accountCommands(string $active, bool $menu): string
    {
        $role = $menu ? ' role="menuitem"' : '';
        $class = $menu ? 'account-menu-item' : 'account-sheet-item';
        $item = static function (string $href, string $icon, string $label, string $key, string $extra = '') use ($active, $role, $class): string {
            return '<a class="' . $class . '" href="' . $href . '"' . $role . ($key === $active ? ' aria-current="page"' : '') . '>'
                . self::icon($icon) . '<span>' . InterfaceText::html($label) . '</span>' . $extra . '</a>';
        };
        $coin = '<span class="account-item-meta" data-token-total>…</span>';
        // The menuitem variant carries the full language name; the sheet uses it without the menu role.
        $language = InterfaceText::languageLink($class . ' account-language', 'menuitem');
        if (!$menu) $language = str_replace('role="menuitem" ', '', $language);
        $language = preg_replace('/(<a [^>]*>)/', '$1' . self::icon('globe') . '<span>' . InterfaceText::html('nav.language') . '</span><span class="account-item-meta">', $language, 1) ?? $language;
        $language = str_replace('</a>', '</span></a>', $language);
        // Usage opens in place (like a native account popover); it never navigates away.
        $usage = '<button type="button" class="' . $class . '" data-account-usage aria-expanded="false"' . $role . '>'
            . self::icon('usage') . '<span>' . InterfaceText::html('nav.usage') . '</span>' . $coin . self::icon('chevron') . '</button>';
        $radio = $menu ? 'menuitemradio' : 'radio';
        $themes = '';
        foreach (['light'=>'nav.themeLight', 'dark'=>'nav.themeDark', 'system'=>'nav.themeSystem'] as $value => $label) {
            $themes .= '<button type="button" role="' . $radio . '" aria-checked="false" data-appearance-choice="' . $value . '">' . InterfaceText::html($label) . '</button>';
        }
        $appearance = '<div class="account-appearance"' . ($menu ? ' role="presentation"' : '') . '>' . self::icon('theme')
            . '<span id="' . ($menu ? 'menu' : 'sheet') . '-appearance-label">' . InterfaceText::html('nav.appearance') . '</span>'
            . '<div class="account-segment" role="' . ($menu ? 'group' : 'radiogroup') . '" aria-labelledby="' . ($menu ? 'menu' : 'sheet') . '-appearance-label">' . $themes . '</div></div>';
        $effects = '<button type="button" class="' . $class . ' account-effects" data-appearance-effects role="' . ($menu ? 'menuitemcheckbox' : 'switch') . '" aria-checked="false">'
            . self::icon('sparkles') . '<span>' . InterfaceText::html('common.reduceEffects') . '</span><span class="account-switch" aria-hidden="true"></span></button>';
        return $item('/profile', 'account', 'nav.manageAccount', 'profile')
            . $usage
            . $item('/store', 'plans', 'nav.explorePlans', 'billing')
            . $language
            . $appearance . $effects
            . '<span class="account-separator" role="separator"></span>'
            . $item('/support', 'support', 'nav.support', 'support')
            . '<button type="button" class="' . $class . '" data-feedback-open' . $role . '>' . self::icon('feedback') . '<span>' . InterfaceText::html('nav.feedback') . '</span></button>'
            . '<span class="account-separator" role="separator"></span>'
            . '<button type="button" class="' . $class . ' account-signout"' . ($menu ? ' id="account-menu-logout"' : ' data-account-logout') . $role . '>'
            . self::icon('logout') . '<span>' . InterfaceText::html('common.signOut') . '</span></button>';
    }

    /** The Usage view that replaces the account commands in place; filled by the browser from /api/store/usage. */
    private static function accountUsage(bool $menu): string
    {
        $back = InterfaceText::html('common.back');
        return '<section class="account-usage" data-account-usage-view hidden aria-labelledby="' . ($menu ? 'menu' : 'sheet') . '-usage-title">'
            . '<header><button type="button" class="account-usage-back" data-account-usage-back aria-label="' . $back . '" title="' . $back . '">'
            . self::icon('back') . '</button><h3 id="' . ($menu ? 'menu' : 'sheet') . '-usage-title">' . InterfaceText::html('nav.usage') . '</h3></header>'
            . '<div class="account-usage-body" data-account-usage-body aria-live="polite"></div>'
            . '<a class="account-usage-link" href="/store/activity">' . InterfaceText::html('nav.tokens') . self::icon('chevron') . '</a></section>';
    }

    private static function accountIdentity(bool $menu): string
    {
        return '<div class="account-identity"' . ($menu ? ' role="presentation"' : '') . '>'
            . '<span class="topbar-avatar account-avatar" data-account-avatar aria-hidden="true">U</span>'
            . '<span class="account-identity-copy"><strong' . ($menu ? ' class="topbar-user-name" id="topbar-user-name"' : '') . ' data-account-name>'
            . InterfaceText::html('nav.account') . '</strong><small data-account-plan>' . InterfaceText::html('nav.freePlan') . '</small></span></div>';
    }

    public static function studioBack(): string
    {
        $label = InterfaceText::html('studio.exit');
        return '<a class="studio-icon studio-exit" href="/dashboard" aria-label="' . $label . '" title="' . $label . '">'
            . self::icon('back') . '</a>';
    }

    public static function mochiHeaderControls(bool $studio, bool $visibility = true): string
    {
        $label = InterfaceText::html('mochi.show');
        $toggle = $visibility ? '<button type="button" class="' . ($studio ? 'studio-icon ' : '') . 'mochi-header-toggle" data-mochi-visibility hidden aria-controls="mochi-floating-mascot" aria-expanded="false" aria-label="'
            . $label . '" title="' . $label . '"><img src="/img/mochi-coach.webp" width="28" height="28" alt="" decoding="async"></button>' : '';
        return $toggle . self::mochiChatButton($studio ? 'studio-icon mochi-header-chat studio-mochi-chat' : 'mochi-header-chat');
    }

    private static function mochiChatButton(string $class, string $icon = 'conversation'): string
    {
        $label = InterfaceText::html('mochi.chat');
        return '<button type="button" class="' . $class . '" data-mochi-open hidden aria-label="' . $label . '" title="' . $label
            . '" aria-haspopup="dialog" aria-controls="mochi-panel" aria-expanded="false">'
            . self::icon($icon) . '</button>';
    }

    public static function storeNavigation(): string
    {
        $active = Navigation::workspaceActive('store.html');
        return '<nav class="store-navigation" aria-label="' . InterfaceText::html('nav.billing') . '">'
             . '<a href="/store"' . ($active === 'billing' ? ' aria-current="page"' : '') . '>' . self::icon('store')
            . '<span>' . InterfaceText::html('store.packages') . '</span></a>'
            . self::link('tokens', $active)
            . self::link('payments', $active, shortLabel: 'nav.shortPayments') . '</nav>';
    }

    private static function brand(): string
    {
        return '<a href="/dashboard" class="topbar-brand" aria-label="' . InterfaceText::html('nav.kProgress')
            . '">' . Brand::wordmark() . '</a>';
    }

    private static function link(string $key, string $active, string $class = '', bool $menu = false, ?string $shortLabel = null, bool $tab = false): string
    {
        [$path, $label, $icon] = Navigation::WORKSPACE[$key];
        $related = $key === 'billing' && in_array($active, ['tokens', 'payments'], true);
        $symbol = self::tabIcon($icon, $tab && ($key === $active || $related));
        return '<a href="' . $path . '"' . ($class ? ' class="' . $class . '"' : '') . ($key === $active ? ' aria-current="page"' : ($related ? ' data-current="true"' : ''))
            . ($menu ? ' role="menuitem"' : '') . ($key === 'mochi' ? ' data-mochi-room-link' : '')
            . ' aria-label="' . InterfaceText::html($label) . '" title="' . InterfaceText::html($label) . '">' . $symbol . '<span>' . InterfaceText::html($shortLabel ?? $label) . '</span></a>';
    }

    private static function primaryNavigation(string $active): string
    {
        $you = !in_array($active, ['overview', 'studio', 'letters', 'billing', 'tokens', 'payments'], true);
        // Without a photo the tab shows a person glyph drawn like its neighbours; a loaded photo replaces it.
        return self::link('overview', $active, tab: true) . self::link('studio', $active, shortLabel: 'nav.shortResume', tab: true)
            . self::link('letters', $active, shortLabel: 'nav.shortLetters', tab: true)
            . self::link('billing', $active, tab: true)
            . '<button type="button" data-workspace-more aria-haspopup="dialog" aria-controls="workspace-more" aria-expanded="false" aria-label="' . InterfaceText::html('nav.accountMenu') . '"'
            . ($you ? ' data-current="true"' : '')
            . '><span class="topbar-avatar mobile-nav-avatar" data-account-avatar aria-hidden="true"></span>' . self::tabIcon('account', $you)
            . '<span>' . InterfaceText::html('nav.you') . '</span></button>';
    }

    private static function tabIcon(string $name, bool $selected): string
    {
        return $selected && isset(self::SELECTED_TAB_ICONS[$name])
            ? '<svg class="ui-icon ui-icon-filled" viewBox="0 0 24 24" aria-hidden="true">' . self::SELECTED_TAB_ICONS[$name] . '</svg>'
            : self::icon($name);
    }

    private static function sidebar(string $active): string
    {
        $label = InterfaceText::html('nav.toggleSidebar');
        $menuLabel = InterfaceText::html('nav.accountMenu');
        return '<aside class="workspace-sidebar"><div class="workspace-sidebar-head">' . self::brand()
            . '<button type="button" data-workspace-collapse aria-controls="workspace-sidebar-nav" aria-expanded="true" aria-label="'
            . $label . '" title="' . $label . '">' . self::icon('sidebar') . '</button></div>'
            . self::groupedNavigation($active, false)
            . '<div class="workspace-account topbar-user account-menu">'
            . '<div class="account-menu-panel hidden" id="account-menu-panel" role="menu" aria-label="' . $menuLabel . '">'
            . self::accountIdentity(true) . '<div class="account-commands" role="none">' . self::accountCommands($active, true) . '</div>' . self::accountUsage(true) . '</div>'
            . '<button type="button" class="account-menu-toggle workspace-account-toggle" id="account-menu-toggle" aria-haspopup="menu" aria-expanded="false" aria-controls="account-menu-panel" aria-label="' . $menuLabel . '" title="' . $menuLabel . '">'
            . '<span class="topbar-avatar" id="topbar-avatar">U</span><span class="workspace-account-copy"><strong data-account-first-name>'
            . InterfaceText::html('nav.account') . '</strong><small data-account-plan>' . InterfaceText::html('nav.freePlan') . '</small></span>'
            . self::icon('chevrons') . '</button></div></aside>';
    }

    private static function groupedNavigation(string $active, bool $secondaryOnly = true): string
    {
        $markup = '<nav class="workspace-destinations"' . ($secondaryOnly ? '' : ' id="workspace-sidebar-nav"')
            . ' aria-label="' . InterfaceText::html($secondaryOnly ? 'common.more' : 'nav.workspace') . '">';
        foreach (Navigation::WORKSPACE_GROUPS as $label => $links) {
            // Profile and Support live in the account menu; K-Store stays one click away.
            if (!$secondaryOnly && $label === 'nav.account') $links = ['billing'];
            if ($secondaryOnly) $links = array_diff($links, ['overview', 'studio', 'letters', 'billing']);
            if ($links === []) continue;
            $markup .= '<section><h2>' . InterfaceText::html($label) . '</h2>';
            foreach ($links as $key) $markup .= self::link($key, $active);
            $markup .= '</section>';
        }
        return $markup . '</nav>';
    }

    public static function mochiPanel(): string
    {
        $html = <<<'HTML'
<aside class="mochi-float" data-mochi-float aria-label="Mochi">
  <div class="mochi-bubble" data-mochi-bubble hidden>
    <p data-mochi-bubble-text role="status"></p>
    <a href="/store?feature=mochi_play" data-mochi-bubble-adopt hidden>{{i18n.mochi.roomAdopt}} ↗</a>
  </div>
  <div class="mochi-float-stage" id="mochi-floating-mascot" data-mochi-float-stage hidden>
    <button type="button" class="mochi-pet" data-mochi-pet aria-label="{{i18n.mochi.petLabel}}" aria-describedby="mochi-move-help">
      <span class="mochi-pet-shadow" aria-hidden="true"></span>
      <canvas aria-hidden="true"></canvas>
      <img src="/img/mochi-coach.webp" width="124" height="124" alt="" decoding="async" aria-hidden="true">
      <span class="mochi-fx" aria-hidden="true" data-mochi-fx></span>
    </button>
    {{FLOATING_MOCHI_CHAT}}
  </div>
</aside>
<dialog id="mochi-panel" class="mochi-panel" aria-labelledby="mochi-panel-title" hidden>
  <header class="mochi-panel-head">
    <div class="mochi-panel-portrait" aria-hidden="true">
      <img src="/img/mochi-coach.webp" width="42" height="42" alt="" decoding="async" loading="lazy">
    </div>
    <div class="mochi-panel-identity">
      <div class="mochi-panel-name"><h2 id="mochi-panel-title" tabindex="-1">Mochi</h2><span data-mochi-expression>{{i18n.mochi.coach}}</span></div>
      <p class="mochi-kicker" data-mochi-location>{{i18n.nav.workspace}}</p>
    </div>
    <div class="mochi-panel-actions">
      <button type="button" class="mochi-close mochi-clear-button" data-mochi-clear aria-label="{{i18n.mochi.clearChat}}" title="{{i18n.mochi.clearChat}}" hidden>
        <svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"/></svg>
      </button>
      <button type="button" class="mochi-close mochi-options-button" data-mochi-options-button aria-label="{{i18n.mochi.chatOptions}}" aria-controls="mochi-options" aria-expanded="false" hidden>
        <svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg>
      </button>
      <button type="button" class="mochi-close mochi-sleep-button" data-mochi-sleep aria-label="{{i18n.mochi.chatSleep}}" hidden>
        <svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 15a8 8 0 0 1-11-11A8.1 8.1 0 1 0 20 15Z"/></svg>
      </button>
      <button type="button" class="mochi-close" data-mochi-close aria-label="{{i18n.mochi.chatClose}}">
        <svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
      </button>
    </div>
  </header>
  <div class="mochi-empty" data-mochi-locked>
    <p role="status" data-mochi-access-message>{{i18n.mochi.accessChecking}}</p>
    <a class="btn btn-primary" href="/store?feature=mochi_play" data-mochi-packages hidden>{{i18n.mochi.seePackages}}</a>
  </div>
  <div class="mochi-empty" data-mochi-play-only hidden>
    <p>{{i18n.mochi.playOnly}}</p>
    <a class="btn btn-primary" href="/store?feature=mochi_chat">{{i18n.mochi.chatPackages}}</a>
    <button type="button" class="btn btn-secondary" data-mochi-support>{{i18n.mochi.productHelp}}</button>
  </div>
  <div class="mochi-empty" data-mochi-sleep-view hidden>
    <p data-mochi-sleep-copy>{{i18n.mochi.asleepCopy}}</p>
    <button class="btn btn-primary" type="button" data-mochi-wake>{{i18n.mochi.wake}}</button>
    <button type="button" class="btn btn-secondary" data-mochi-support>{{i18n.mochi.productHelp}}</button>
  </div>
  <form class="mochi-intro" data-mochi-intro hidden>
    <div><h3>{{i18n.mochi.introTitle}}</h3><p>{{i18n.mochi.introCopy}}</p></div>
    <label>{{i18n.mochi.introName}} <input class="form-input" name="nickname" maxlength="40" placeholder="{{i18n.mochi.introNameHint}}"></label>
    <label>{{i18n.mochi.introGoal}} <input class="form-input" name="goal" maxlength="150" placeholder="{{i18n.mochi.introGoalHint}}"></label>
    <label>{{i18n.mochi.stage}} <select class="form-select" name="stage"><option value="">{{i18n.mochi.stageNone}}</option><option value="student">{{i18n.mochi.stageStudent}}</option><option value="first-job">{{i18n.mochi.stageFirst}}</option><option value="working">{{i18n.mochi.stageWorking}}</option><option value="career-change">{{i18n.mochi.stageChange}}</option></select></label>
    <div class="mochi-intro-pair">
      <label>{{i18n.mochi.tone}} <select class="form-select" name="tone"><option value="playful">{{i18n.mochi.tonePlayful}}</option><option value="gentle">{{i18n.mochi.toneGentle}}</option><option value="direct">{{i18n.mochi.toneDirect}}</option></select></label>
      <label>{{i18n.mochi.language}} <select class="form-select" name="language"><option value="auto">{{i18n.mochi.languageAuto}}</option><option value="en">English</option><option value="ms">Bahasa Melayu</option></select></label>
    </div>
    <div class="mochi-controls"><button class="btn btn-primary" type="submit">{{i18n.mochi.rememberThis}}</button><button class="btn btn-secondary" type="button" data-mochi-skip>{{i18n.mochi.notNow}}</button></div>
  </form>
  <div id="mochi-options" class="mochi-options" data-mochi-options hidden>
    <h3>{{i18n.mochi.makeYours}}</h3>
    <p data-mochi-saved-goal hidden></p>
    <div class="mochi-controls">
      <button type="button" class="btn btn-secondary" data-mochi-kenal>{{i18n.mochi.tellMochi}}</button>
      <button type="button" class="btn btn-secondary" data-mochi-sound aria-pressed="false" hidden>{{i18n.mochi.sounds}}</button>
      <button type="button" class="btn btn-secondary" data-mochi-live aria-pressed="false" hidden>{{i18n.mochi.liveFeedback}}</button>
      <button type="button" class="btn btn-secondary" data-mochi-memory aria-pressed="false" hidden>{{i18n.mochi.rememberChat}}</button>
      <a class="btn btn-secondary" href="/mochi" data-mochi-room-link>{{i18n.mochi.visitRoom}}</a>
      <button type="button" class="btn btn-secondary" data-mochi-forget hidden>{{i18n.mochi.forget}}</button>
    </div>
    <p class="mochi-fine">{{i18n.mochi.agentPrivacy}}</p>
    <p class="mochi-fine" data-mochi-lookup-hint hidden>{{i18n.mochi.lookupHint}}</p>
  </div>
  <div class="mochi-empty" data-mochi-clear-view hidden>
    <h3>{{i18n.mochi.clearChat}}</h3>
    <p>{{i18n.mochi.clearChatPrompt}}</p>
    <div class="mochi-controls">
      <button type="button" class="btn btn-secondary" data-mochi-cancel-clear>{{i18n.common.cancel}}</button>
      <button type="button" class="btn btn-primary" data-mochi-confirm-clear>{{i18n.mochi.clearChat}}</button>
    </div>
  </div>
  <div class="mochi-chat" data-mochi-chat hidden>
    <div class="mochi-history" data-mochi-history role="log" aria-label="{{i18n.mochi.chat}}" aria-live="polite" aria-relevant="additions" tabindex="0"></div>
    <div class="mochi-chat-dock">
      <p class="mochi-field-note" data-mochi-field-note hidden></p>
      <div class="mochi-quick">
        <button type="button" data-mochi-share hidden>{{i18n.mochi.chatShare}}</button>
        <button type="button" data-mochi-resume aria-pressed="false" aria-describedby="mochi-context-copy" title="{{i18n.mochi.chatResumeHint}}" hidden>{{i18n.mochi.chatResume}}</button>
        <button type="button" data-mochi-retry hidden>{{i18n.common.retry}}</button>
        <button type="button" data-mochi-support>{{i18n.mochi.productHelp}}</button>
        <button type="button" data-mochi-back-chat hidden>{{i18n.mochi.chatBack}}</button>
      </div>
      <p class="sr-only" id="mochi-context-copy">{{i18n.mochi.chatResumeHint}}</p>
      <form class="mochi-composer" data-mochi-compose>
        <label class="sr-only" for="mochi-message">{{i18n.mochi.chatMessage}}</label>
        <textarea id="mochi-message" name="message" maxlength="2400" rows="1" enterkeyhint="send"></textarea>
        <button type="submit" aria-label="{{i18n.mochi.chatSend}}" class="btn btn-primary">
          <svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg>
        </button>
      </form>
      <p class="mochi-fine" data-mochi-model hidden></p>
    </div>
  </div>
  <p class="mochi-panel-status" data-mochi-status role="status" hidden></p>
</dialog>
<p class="sr-only" id="mochi-move-help">{{i18n.mochi.move}}</p>
HTML;
        return str_replace('{{FLOATING_MOCHI_CHAT}}', self::mochiChatButton('mochi-float-chat', 'more'), $html);
    }

    public static function mobileNavigation(string $file): string
    {
        $active = Navigation::workspaceActive($file);
        [$mochiPath, $mochiLabel, $mochiIcon] = Navigation::WORKSPACE['mochi'];
        return '<nav class="mobile-product-nav" aria-label="' . InterfaceText::html('nav.workspace') . '">' . self::primaryNavigation($active) . '</nav>'
            . '<dialog class="workspace-more account-sheet" id="workspace-more" aria-labelledby="workspace-more-title"><header><h2 id="workspace-more-title">'
            . InterfaceText::html('nav.account') . '</h2><button type="button" class="account-sheet-close" data-workspace-more-close autofocus aria-label="'
            . InterfaceText::html('common.close') . '" title="' . InterfaceText::html('common.close') . '">' . self::icon('close') . '</button></header>'
            . '<div class="account-commands">'
            . '<a class="account-sheet-identity" href="/profile">' . self::accountIdentity(false) . self::icon('chevron') . '</a>'
            . '<nav class="account-sheet-group" aria-label="' . InterfaceText::html('nav.workspace') . '">'
            . '<a class="account-sheet-item" href="' . $mochiPath . '" data-mochi-room-link' . ($active === 'mochi' ? ' aria-current="page"' : '') . '>'
            . self::icon($mochiIcon) . '<span>' . InterfaceText::html($mochiLabel) . '</span></a></nav>'
            . '<div class="account-sheet-group">' . self::accountCommands($active, false) . '</div></div>'
            . self::accountUsage(false) . '</dialog>';
    }
}
