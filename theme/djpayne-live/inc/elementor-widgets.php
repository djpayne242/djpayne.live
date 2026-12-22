<?php
/**
 * DJ Payne Live — Elementor widgets. Loaded only when Elementor registers widgets.
 * Every widget is built from the section definitions in inc/sections.php; its controls start
 * from the Customizer values, so an untouched widget always follows Appearance → Customize.
 */
if (!defined('ABSPATH')) exit;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Widget_Base;

abstract class DJL_El_Base extends Widget_Base {
	protected $djl = '';
	protected $djl_cond = [];

	public function get_name() { return 'djl-' . str_replace('_', '-', $this->djl); }
	public function get_title() { $d = djl_section_defs()[$this->djl]; return 'DJ Payne · ' . $d['title']; }
	public function get_icon() { return djl_section_defs()[$this->djl]['icon'] ?? 'eicon-star'; }
	public function get_categories() { return ['djpayne']; }
	public function get_keywords() { return ['dj', 'payne', 'djpayne', strtolower(djl_section_defs()[$this->djl]['title'])]; }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return true; }

	private function el_control($id, $f, $cur, $target) {
		$t = $f['type'];
		$a = ['label' => $f['label'], 'label_block' => !in_array($t, ['toggle', 'number', 'select'], true)];
		switch ($t) {
			case 'image': $a += ['type' => Controls_Manager::MEDIA, 'default' => ['url' => (string) $cur, 'id' => '']]; break;
			case 'toggle': $a += ['type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => empty($cur) ? '' : 'yes', 'label_on' => 'Show', 'label_off' => 'Hide']; break;
			case 'number': $a += ['type' => Controls_Manager::NUMBER, 'default' => (int) $cur, 'min' => 0]; break;
			case 'select': $a += ['type' => Controls_Manager::SELECT, 'options' => $f['options'], 'default' => (string) $cur]; break;
			case 'textarea': case 'html': $a += ['type' => Controls_Manager::TEXTAREA, 'rows' => $t === 'html' ? 3 : 4, 'default' => (string) $cur]; break;
			default: $a += ['type' => Controls_Manager::TEXT, 'default' => (string) $cur];
		}
		if ($t === 'url') $a['description'] = 'Shortcuts: {book} booking page · {tel} phone · {youtube} · {home}/services/';
		if ($this->djl_cond && $target === $this) $a['condition'] = $this->djl_cond;
		$target->add_control($id, $a);
	}

	protected function register_controls() {
		$def = djl_section_defs()[$this->djl];
		$cur = djl_get($this->djl);
		$this->start_controls_section('djl_content', ['label' => $def['title']]);
		$cz = !empty($def['cz']);
		if ($cz) {
			$this->add_control('djl_source', [
				'label' => 'Content', 'type' => Controls_Manager::SELECT, 'default' => 'customizer', 'label_block' => true,
				'options' => ['customizer' => 'From Appearance → Customize (shared)', 'custom' => 'Custom for this widget'],
			]);
			$url = admin_url('customize.php?autofocus[section]=djl_sec_' . $this->djl);
			$this->add_control('djl_note', ['type' => Controls_Manager::RAW_HTML, 'content_classes' => 'elementor-descriptor', 'condition' => ['djl_source!' => 'custom'],
				'raw' => '<div style="line-height:1.5">This widget shows the settings from <b>Appearance → Customize → DJ Payne Live → ' . esc_html($def['title']) . '</b> — change them there and every page using this widget updates.<br><br><a href="' . esc_url($url) . '" target="_blank">Open the Customizer ↗</a><br><br>Want different content just here? Choose <b>Custom for this widget</b> above.</div>']);
			if (!empty($def['desc'])) $this->add_control('djl_desc', ['type' => Controls_Manager::RAW_HTML, 'content_classes' => 'elementor-descriptor', 'raw' => '<div style="line-height:1.5">' . esc_html($def['desc']) . '</div>']);
		} elseif (!empty($def['desc'])) {
			$this->add_control('djl_note', ['type' => Controls_Manager::RAW_HTML, 'raw' => '<div style="line-height:1.5">' . esc_html($def['desc']) . '</div>', 'content_classes' => 'elementor-descriptor']);
		}
		$this->djl_cond = $cz ? ['djl_source' => 'custom'] : [];
		foreach ($def['fields'] as $k => $raw) {
			$f = djl_field($raw);
			if ($f['type'] !== 'list') { $this->el_control($k, $f, $cur[$k] ?? $f['default'], $this); continue; }
			$rep = new Repeater();
			foreach ($f['sub'] as $sk => $sraw) {
				$sf = $sraw[1] === 'select' ? ['label' => $sraw[0], 'type' => 'select', 'options' => $sraw[2]] : ['label' => $sraw[0], 'type' => $sraw[1]];
				$this->el_control($sk, $sf, $sraw[1] === 'select' ? array_key_first($sraw[2]) : '', $rep);
			}
			$items = [];
			foreach ((array) ($cur[$k] ?? []) as $it) {
				$row = [];
				foreach ($f['sub'] as $sk => $sraw) $row[$sk] = $sraw[1] === 'image' ? ['url' => (string) ($it[$sk] ?? ''), 'id' => ''] : ($it[$sk] ?? '');
				$items[] = $row;
			}
			$first = array_key_first($f['sub']);
			$titleKey = isset($f['sub']['title']) ? 'title' : (isset($f['sub']['name']) ? 'name' : (isset($f['sub']['label']) ? 'label' : $first));
			$this->add_control($k, [
				'label' => $f['label'], 'type' => Controls_Manager::REPEATER, 'fields' => $rep->get_controls(), 'default' => $items,
				'title_field' => $f['sub'][$titleKey][1] === 'image' ? '{{{ "' . esc_js($f['label']) . '" }}}' : '{{{ ' . $titleKey . ' }}}',
				'max_items' => $f['max'],
			] + ($this->djl_cond ? ['condition' => $this->djl_cond] : []));
		}
		$this->end_controls_section();
	}

	/** Elementor settings → plain section values. */
	protected function values() {
		$s = $this->get_settings_for_display();
		$out = [];
		foreach (djl_section_defs()[$this->djl]['fields'] as $k => $raw) {
			$f = djl_field($raw);
			if (!array_key_exists($k, $s)) continue;
			$v = $s[$k];
			if ($f['type'] === 'image') $v = is_array($v) ? (string) ($v['url'] ?? '') : (string) $v;
			elseif ($f['type'] === 'toggle') $v = $v === 'yes' ? 1 : 0;
			elseif ($f['type'] === 'list') {
				$items = [];
				$first = array_key_first($f['sub']);
				foreach ((array) $v as $it) {
					$row = [];
					foreach ($f['sub'] as $sk => $sraw) { $x = $it[$sk] ?? ''; $row[$sk] = $sraw[1] === 'image' ? (is_array($x) ? (string) ($x['url'] ?? '') : (string) $x) : $x; }
					if (trim((string) $row[$first]) !== '') $items[] = $row;
				}
				$v = $items;
			}
			$out[$k] = $v;
		}
		return $out;
	}

	protected function render() {
		$def = djl_section_defs()[$this->djl];
		$src = $this->get_settings('djl_source');
		$saved = (array) $this->get_data('settings');
		// Widgets saved before this section had a "shared" option keep their own content.
		if (!isset($saved['djl_source']) && array_intersect_key($saved, $def['fields'])) $src = 'custom';
		$v = (!empty($def['cz']) && $src !== 'custom') ? null : $this->values();
		if (in_array($this->djl, ['cta', 'footer'], true)) {
			// Footer pieces need the footer background when used outside the theme's footer.
			echo '<div class="site-footer djl-ft-' . esc_attr($this->djl) . '">';
			djl_render($this->djl, $v);
			echo '</div>';
			return;
		}
		djl_render($this->djl, $v);
	}
}

/* one small class per section (Elementor needs a class per widget) */
class DJL_W_Hero extends DJL_El_Base { protected $djl = 'hero'; }
class DJL_W_Ticker extends DJL_El_Base { protected $djl = 'ticker'; }
class DJL_W_Intro extends DJL_El_Base { protected $djl = 'intro'; }
class DJL_W_Packages extends DJL_El_Base { protected $djl = 'packages'; }
class DJL_W_Calendar extends DJL_El_Base { protected $djl = 'calendar'; }
class DJL_W_Services extends DJL_El_Base { protected $djl = 'services'; }
class DJL_W_How extends DJL_El_Base { protected $djl = 'how'; }
class DJL_W_Why extends DJL_El_Base { protected $djl = 'why'; }
class DJL_W_Team extends DJL_El_Base { protected $djl = 'team'; }
class DJL_W_Mixes extends DJL_El_Base { protected $djl = 'mixes'; }
class DJL_W_Gallery extends DJL_El_Base { protected $djl = 'gallery'; }
class DJL_W_Contact extends DJL_El_Base { protected $djl = 'contact'; }
class DJL_W_Cta extends DJL_El_Base { protected $djl = 'cta'; }
class DJL_W_Footer extends DJL_El_Base { protected $djl = 'footer'; }
class DJL_W_Page_Hero extends DJL_El_Base { protected $djl = 'page_hero'; }
class DJL_W_Booking extends DJL_El_Base { protected $djl = 'booking'; }
class DJL_W_Faq extends DJL_El_Base { protected $djl = 'faq'; }
class DJL_W_About_Story extends DJL_El_Base { protected $djl = 'about_story'; }
class DJL_W_Values extends DJL_El_Base { protected $djl = 'values'; }
class DJL_W_Contact_Form extends DJL_El_Base { protected $djl = 'contact_form'; }
class DJL_W_Map extends DJL_El_Base { protected $djl = 'map'; }
