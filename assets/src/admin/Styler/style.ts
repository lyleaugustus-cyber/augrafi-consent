export const LAYOUTS = ['bar-bottom', 'bar-top', 'box-bl', 'box-br', 'box-tl', 'box-tr', 'popup'] as const;
export const BUTTONS = ['solid', 'outline', 'pill'] as const;
export const ORDERS = ['reject-accept', 'accept-reject'] as const;
export const ICONS = ['cookie', 'shield', 'gear'] as const;
export const FLOAT_POSITIONS = ['bl', 'br'] as const;

export interface StyleColors {
	bg: string;
	text: string;
	link: string;
	primary_bg: string;
	primary_text: string;
	secondary_bg: string;
	secondary_text: string;
	secondary_border: string;
	toggle_on: string;
	overlay: string;
}

/** Mirrors PHP StyleSettings::get(). */
export interface Style {
	layout: (typeof LAYOUTS)[number];
	box_width: number;
	colors: StyleColors;
	overlay_opacity: number;
	font_family: string;
	font_size: number;
	radius_banner: number;
	radius_button: number;
	border_width: number;
	shadow: number;
	button_preset: (typeof BUTTONS)[number];
	preferences_as_link: boolean;
	button_order: (typeof ORDERS)[number];
	logo_id: number;
	logo_size: number;
	floating_icon: (typeof ICONS)[number];
	floating_position: (typeof FLOAT_POSITIONS)[number];
	/** Absent from the REST response for client admins while Agency mode is on. */
	custom_css?: string;
}

/** Mirrors PHP StyleSettings::defaults(); used until the saved style has loaded. */
export const DEFAULT_STYLE: Style = {
	layout: 'bar-bottom',
	box_width: 400,
	colors: {
		bg: '#ffffff',
		text: '#1f2937',
		link: '#1d4ed8',
		primary_bg: '#1d4ed8',
		primary_text: '#ffffff',
		secondary_bg: '#ffffff',
		secondary_text: '#1f2937',
		secondary_border: '#6b7280',
		toggle_on: '#1d4ed8',
		overlay: '#000000',
	},
	overlay_opacity: 0.5,
	font_family: 'inherit',
	font_size: 15,
	radius_banner: 8,
	radius_button: 6,
	border_width: 1,
	shadow: 1,
	button_preset: 'solid',
	preferences_as_link: false,
	button_order: 'reject-accept',
	logo_id: 0,
	logo_size: 32,
	floating_icon: 'cookie',
	floating_position: 'bl',
	custom_css: '',
};
