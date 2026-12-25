# Djebel FAQ Plugin

A minimalistic and user-friendly FAQ plugin for Djebel applications. Features collapsible accordion-style FAQ items with smooth animations and clean design.

## Features

- ✅ **Collapsible Design** - Clean accordion-style FAQ items
- ✅ **Minimalistic CSS** - Super clean and modern styling
- ✅ **Responsive Design** - Works perfectly on all devices
- ✅ **Auto-generated IDs** - SHA1-based IDs for each FAQ item
- ✅ **Smooth Animations** - Elegant expand/collapse transitions
- ✅ **Accessible** - Proper ARIA attributes and keyboard navigation
- ✅ **Customizable** - Easy to modify and extend
- ✅ **Sample Data** - Includes example FAQ content
- ✅ **Hook System** - Extensible with Djebel hooks and filters

## Installation

1. Place the plugin folder in your `dj-app/dj-content/plugins/` directory
2. The plugin will automatically load when Djebel starts
3. CSS and JavaScript are automatically included when the shortcode is used
4. Add the lib that cleans the answers' HTML, `djebel-core-lib-html`, to the site's `.ht_djebel/app/lib/`. Without it the plugin is skipped and the log says so:

```bash
git submodule add https://github.com/djebel-app-libs/djebel-core-lib-html.git \
    .ht_djebel/app/lib/djebel-core-lib-html
```

## Usage

### Basic Shortcode

```
[djebel-faq]
```

### Shortcode with Custom Title

```
[djebel-faq title="Help & Support"]
```

### Shortcode with Alignment

```
[djebel-faq align="center"]
[djebel-faq align="right"]
[djebel-faq title="FAQ" align="center"]
```

### Shortcode with Title Control

```
[djebel-faq render_title="1"]
[djebel-faq title="Custom FAQ" render_title="1"]
[djebel-faq title="Help Center" render_title="1" align="center"]
```

### Shortcode with Different Collections

```
[djebel-faq id="technical"]
[djebel-faq id="support" title="Support FAQ"]
[djebel-faq id="general" align="center"]
[djebel-faq id="billing" title="Billing Questions" align="center"]
[djebel-faq id="api" title="API Documentation" render_title="1"]
```

## Shortcode Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `title` | string | `"Frequently Asked Questions"` | Custom title for the FAQ section (always renders when provided) |
| `align` | string | `"left"` | Alignment of the FAQ container (left, center, right) |
| `render_title` | boolean | `0` | Whether to display the default title (0 = hidden, 1 = visible) |
| `id` | string | `"default"` | FAQ collection ID to load from data directory |

### Parameter Examples

**Default FAQ section:**
```
[djebel-faq]
```

**Custom title:**
```
[djebel-faq title="Product Support"]
```

**Help section:**
```
[djebel-faq title="Need Help?"]
```

**Center-aligned FAQ:**
```
[djebel-faq align="center"]
```

**Right-aligned FAQ with custom title:**
```
[djebel-faq title="Product Support" align="right"]
```

**FAQ with default title displayed:**
```
[djebel-faq render_title="1"]
```

**Custom title (always shows when provided):**
```
[djebel-faq title="Help Center" align="center"]
```

**Clean FAQ without title (default):**
```
[djebel-faq]
```

**Different collection with custom title:**
```
[djebel-faq id="technical" title="Technical Support"]
```

**More Collection Examples:**
```
[djebel-faq id="support" title="Customer Support" align="center"]
[djebel-faq id="billing" title="Billing Questions"]
[djebel-faq id="api" title="API Documentation" render_title="1"]
[djebel-faq id="features" align="right"]
[djebel-faq id="troubleshooting" title="Troubleshooting Guide"]
```

## FAQ Data Structure

The plugin uses a simple array structure for FAQ data:

```php
$faq_data = [
    [
        'title' => 'Your Question Here',
        'content' => '<p>Your answer with HTML support</p>',
        'id' => 'auto_generated_id'
    ],
    // ... more FAQ items
];
```

### Data Fields

- **`title`** - The question/title displayed in the FAQ item
- **`content`** - The answer content (supports HTML): `p br strong em u ul ol li a h1-h6 blockquote code pre`, with `href` and `title` on a link and `class` on `code` and `pre`. Any other tag or attribute is taken out
- **`id`** - Auto-generated unique identifier (first 8 characters of SHA1 hash)

## Customization

### CSS Classes

The plugin uses the following CSS classes for styling:

- `.djebel-plugin-faq-container` - Main FAQ container
- `.djebel-plugin-faq-title` - FAQ section title
- `.djebel-plugin-faq-list` - FAQ items container
- `.djebel-plugin-faq-item` - Individual FAQ item
- `.djebel-plugin-faq-question` - Clickable question button
- `.djebel-plugin-faq-answer` - Collapsible answer container
- `.djebel-plugin-faq-answer-content` - Answer content wrapper
- `.djebel-plugin-faq-icon` - Plus/minus icon

### Hooks and Filters

A listener that returns the wrong kind of value, or forgets to return, leaves the plugin's own value in place.

| Hook | Kind | What it gets | What a listener can do |
|------|------|--------------|------------------------|
| `app.plugin.faq.params` | filter | the shortcode's params (`title`, `align`, `render_title`, `id`) | set a default for every page; an array replaces the params |
| `app.plugin.faq.list_start` | action | `$ctx`: `params`, `faq_data` | print inside the list, before the answers |
| `app.plugin.faq.list_end` | action | `$ctx`: `params`, `faq_data` | print inside the list, after the answers |
| `app.plugin.faq.print_assets` | filter | `true`, `$ctx`: `params`, `faq_data` | return an off word (`0`, `false`, `no`, `off`) to keep this plugin's CSS and JS out; asked for every FAQ on the page |
| `app.plugin.faq.cache_params` | filter | how the list is cached (`ttl`, `enabled`), `$ctx`: `collection_id` | change the time or switch the cache off; the list always stays in this plugin's own cache files |
| `app.plugin.faq.collection_id` | filter | the collection's id | pick another collection; the id is made a slug, and an empty one keeps the plugin's |
| `app.plugin.faq.data_dir` | filter | the collection's folder, `$ctx`: `collection_id` | keep the answers in another folder |
| `app.plugin.faq.scan_for_json` | filter | `false` | return `true` to also read `*.json` answers |
| `app.plugin.faq.item` | filter | one answer as its file gave it, `$ctx`: `file`, `ext` (`md` or `json`), `meta` (the whole front matter) | change the answer, or return `[]` to leave it out |
| `app.plugin.faq.hash` | filter | the answer's id, `$ctx`: `meta` | set the id; a text or a whole number |
| `app.plugin.faq.data` | filter | the whole sorted list | add, remove or change answers before they are cleaned and cached |
| `app.plugin.faq.allowed_tags` | filter | the HTML tags an answer may keep, `$ctx`: `content` | take tags out; a tag the plugin doesn't allow can't be added |
| `app.plugin.faq.sort_by` | filter | the field the sort compares first (`plugins.djebel-faq.sort_by`, default `file`) | pick another field |
| `app.plugin.faq.sort_fields` | filter | every field the sort compares, first to last, `$ctx`: `sort_by` | reorder them or add your own front matter field |
| `app.plugin.faq.sort_value` | filter | the value one answer is compared by, `$ctx`: `item`, `field` | turn a field into something that sorts; a text or a number, `''` meaning the answer has none |
| `app.plugin.faq.compare` | filter | the order of two answers (below 0, 0 or above 0), `$ctx`: `item_a`, `item_b` | decide the order; a whole number |

The answers' HTML is cleaned after every filter that can change it, so no listener can put an unsafe tag into the page.

### Example Customization

**Add custom FAQ data:**
```php
function my_custom_faq_data($faq_data) {
    $custom_faq = [
        'title' => 'Custom Question',
        'content' => '<p>Custom answer with <strong>HTML</strong> support</p>',
        'id' => 'custom_001'
    ];
    
    array_unshift($faq_data, $custom_faq);
    return $faq_data;
}

Dj_App_Hooks::addFilter('app.plugin.faq.data', 'my_custom_faq_data');
```

**Replace all FAQ data:**
```php
function replace_faq_data($faq_data) {
    return [
        [
            'title' => 'How do I get started?',
            'content' => '<p>Getting started is easy! Just follow our step-by-step guide.</p>',
            'id' => 'start_001'
        ],
        [
            'title' => 'What are the system requirements?',
            'content' => '<p>Djebel requires PHP 7.4+ and a modern web server.</p>',
            'id' => 'req_001'
        ]
    ];
}

Dj_App_Hooks::addFilter('app.plugin.faq.data', 'replace_faq_data');
```

## Creating Different FAQ Collections

To create different FAQ collections, create subdirectories in the data folder, `dj-content/data/app/plugins/djebel-faq/`. A collection that isn't there is looked for in `.ht_djebel/data/app/plugins/djebel-faq/`.

```
dj-content/data/app/plugins/djebel-faq/
├── default/           # Default collection (id="default")
│   ├── 001-general.md
│   └── 002-installation.md
├── technical/         # Technical collection (id="technical")
│   ├── 001-api.md
│   └── 002-debugging.md
└── billing/           # Billing collection (id="billing")
    ├── 001-payments.md
    └── 002-refunds.md
```

Each collection directory holds one markdown file per answer: its front matter carries the `title`, and its text is the answer. The collection ID in the shortcode corresponds to the directory name. JSON answers are read only when the `app.plugin.faq.scan_for_json` filter says so.

## Design Features

### Visual Elements

- **Clean Typography** - Modern, readable fonts
- **Subtle Borders** - Light gray borders for definition
- **Hover Effects** - Smooth hover transitions
- **Focus States** - Accessible focus indicators
- **Responsive Layout** - Mobile-optimized design

### Icons

- **Collapsed State** - Plus (+) icon
- **Expanded State** - Minus (-) icon (rotated plus)
- **Smooth Rotation** - CSS transform animations

### Animations

- **Expand/Collapse** - Smooth height transitions
- **Icon Rotation** - 45-degree rotation for minus icon
- **Hover Effects** - Background color changes

## Browser Compatibility

- ✅ Chrome 60+
- ✅ Firefox 55+
- ✅ Safari 12+
- ✅ Edge 79+
- ✅ Mobile browsers

## Accessibility

- **Keyboard Navigation** - Full keyboard support
- **ARIA Attributes** - Proper `aria-expanded` states
- **Focus Management** - Clear focus indicators
- **Screen Reader Support** - Semantic HTML structure

## Requirements

- **PHP:** 7.4 or higher
- **Djebel App:** 1.0.0 or higher
- **Lib:** `djebel-core-lib-html`
- **JavaScript:** Enabled (for interactive functionality)

## Changelog

### Version 1.0.0
- Initial release
- Collapsible FAQ functionality
- Minimalistic design
- Sample FAQ data included
- Responsive layout
- Accessibility features
- Hook system integration

## Support

For support, feature requests, or bug reports, please contact the development team.

## License

This plugin is licensed under GPL v2 or later.

---

**Author:** Svetoslav Marinov (Slavi)  
**Company:** Orbisius  
**Website:** https://orbisius.com