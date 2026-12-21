/**
 * One colour in, a whole ramp out.
 *
 * A centre picks a single colour at setup. Everything the interface wears - the sidebar,
 * the buttons, the links, the selected nav item, the focus ring, the tinted panels and the
 * badge fills - is derived from it here, so a centre on green and a centre on purple see
 * their own institution and never the deployment's teal.
 */

const HEX = /^#?([0-9a-fA-F]{6})$/;

export interface Ramp {
  base: string;
  dark: string;
  deep: string;
  soft: string;
  tint: string;
  on: string;
  ring: string;
  glow: string;
  light: string;
}

const parse = (hex: string): [number, number, number] | null => {
  const match = HEX.exec(hex.trim());

  if (match === null) return null;

  const value = match[1];

  return [parseInt(value.slice(0, 2), 16), parseInt(value.slice(2, 4), 16), parseInt(value.slice(4, 6), 16)];
};

const hex = (r: number, g: number, b: number): string =>
  "#" +
  [r, g, b]
    .map((one) => Math.max(0, Math.min(255, Math.round(one))).toString(16).padStart(2, "0"))
    .join("");

/** Toward black when `amount` is positive, toward white when it is negative. */
const mix = (colour: [number, number, number], amount: number): string => {
  const target = amount >= 0 ? 0 : 255;
  const weight = Math.abs(amount);

  return hex(
    colour[0] + (target - colour[0]) * weight,
    colour[1] + (target - colour[1]) * weight,
    colour[2] + (target - colour[2]) * weight,
  );
};

const luminance = ([r, g, b]: [number, number, number]): number => {
  const channel = (value: number): number => {
    const scaled = value / 255;

    return scaled <= 0.03928 ? scaled / 12.92 : ((scaled + 0.055) / 1.055) ** 2.4;
  };

  return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
};

const contrast = (a: number, b: number): number => (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);

/**
 * The ramp for one colour.
 *
 * `on` is the colour that reads on top of `base`: white where the centre's colour is dark
 * enough for it (4.5:1), the ink where it is not, so a pale yellow centre gets dark text on
 * its buttons instead of white on white.
 */
export function rampFor(colour: string | null | undefined): Ramp {
  const rgb = parse(typeof colour === "string" ? colour : "") ?? [14, 94, 87];
  const base = hex(rgb[0], rgb[1], rgb[2]);
  const baseLuminance = luminance(rgb);
  const whiteContrast = contrast(baseLuminance, 1);
  const inkContrast = contrast(baseLuminance, luminance([11, 35, 33]));

  return {
    base,
    dark: mix(rgb, 0.22),
    deep: mix(rgb, 0.62),
    soft: mix(rgb, -0.9),
    tint: mix(rgb, -0.96),
    on: whiteContrast >= 4.5 || whiteContrast >= inkContrast ? "#ffffff" : "#0b2321",
    ring: `${base}33`,
    glow: `${base}1f`,
    light: mix(rgb, -0.45),
  };
}

/** Every variable the interface reads, as one object the shell writes onto the root. */
export function brandVariables(colour: string | null | undefined): Record<string, string> {
  const ramp = rampFor(colour);

  return {
    "--brand": ramp.base,
    "--brand-dark": ramp.dark,
    "--brand-deep": ramp.deep,
    "--brand-soft": ramp.soft,
    "--brand-tint": ramp.tint,
    "--brand-on": ramp.on,
    "--brand-ring": ramp.ring,
    "--brand-glow": ramp.glow,
    "--brand-light": ramp.light,
  };
}
