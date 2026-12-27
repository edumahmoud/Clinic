/**
 * One colour in, a whole ramp out.
 *
 * A centre picks a single colour at setup. Everything the interface wears - the sidebar,
 * the buttons, the links, the selected nav item, the focus ring, the tinted panels and the
 * badge fills - is derived from it here, so a centre on green and a centre on purple see
 * their own institution and never the deployment's teal.
 */

const HEX = /^#?([0-9a-fA-F]{6})$/;

/** The ink the whole console writes in, and the colour a pale surface carries its words in. */
const INK_HEX = "#221e18";

export interface Ramp {
  base: string;
  secondary: string;
  secondarySoft: string;
  secondaryOn: string;
  dark: string;
  deep: string;
  soft: string;
  tint: string;
  on: string;
  ring: string;
  glow: string;
  light: string;
  darkOn: string;
  rail: string;
  railOn: string;
  railLine: string;
  railActive: string;
  railBar: string;
  railAccentInk: string;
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

/** The same mix as a triplet, for the places that need to measure it. */
const mixToRgb = (colour: [number, number, number], amount: number): [number, number, number] => {
  const target = amount >= 0 ? 0 : 255;
  const weight = Math.abs(amount);

  return [
    colour[0] + (target - colour[0]) * weight,
    colour[1] + (target - colour[1]) * weight,
    colour[2] + (target - colour[2]) * weight,
  ];
};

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
const toHsl = ([r, g, b]: [number, number, number]): [number, number, number] => {
  const rn = r / 255;
  const gn = g / 255;
  const bn = b / 255;
  const max = Math.max(rn, gn, bn);
  const min = Math.min(rn, gn, bn);
  const lightness = (max + min) / 2;
  const delta = max - min;

  if (delta === 0) return [0, 0, lightness];

  const saturation = delta / (1 - Math.abs(2 * lightness - 1));
  let hue: number;

  if (max === rn) hue = ((gn - bn) / delta) % 6;
  else if (max === gn) hue = (bn - rn) / delta + 2;
  else hue = (rn - gn) / delta + 4;

  return [(hue * 60 + 360) % 360, saturation, lightness];
};

const fromHsl = (h: number, s: number, l: number): [number, number, number] => {
  const c = (1 - Math.abs(2 * l - 1)) * s;
  const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
  const m = l - c / 2;
  const [r, g, b] =
    h < 60 ? [c, x, 0] : h < 120 ? [x, c, 0] : h < 180 ? [0, c, x] : h < 240 ? [0, x, c] : h < 300 ? [x, 0, c] : [c, 0, x];

  return [(r + m) * 255, (g + m) * 255, (b + m) * 255];
};

const relative = (rgb: [number, number, number]): number => luminance(rgb);

/**
 * A second colour, from the first.
 *
 * The centre picks one colour; a palette needs two that belong together. The second is the
 * first rotated far enough round the wheel to be a different colour rather than a lighter
 * one (165 degrees, so a green centre gets a warm plum and a blue centre a warm coral),
 * then pushed darker or lighter until it stands away from the page it sits on and from the
 * centre's own colour - a secondary that cannot be told apart is decoration, not a second
 * colour.
 */
function secondaryFor(rgb: [number, number, number], baseLuminance: number): {
  colour: [number, number, number];
  hex: string;
} {
  const [hue, saturation] = toHsl(rgb);
  const page = luminance([247, 244, 238]);
  const wanted = Math.min(0.85, Math.max(0.45, saturation));

  for (const shift of [165, 195, 150, 210, 180]) {
    for (const lightness of [0.42, 0.36, 0.5, 0.3, 0.56, 0.62]) {
      const candidate = fromHsl((hue + shift) % 360, wanted, lightness);
      const luminanceOfCandidate = relative(candidate);
      const againstPage = contrast(luminanceOfCandidate, page);
      const againstBase = contrast(luminanceOfCandidate, baseLuminance);

      if (againstPage >= 3 && againstBase >= 1.6) {
        return { colour: candidate, hex: hex(candidate[0], candidate[1], candidate[2]) };
      }
    }
  }

  const fallback = fromHsl((hue + 165) % 360, wanted, 0.4);

  return { colour: fallback, hex: hex(fallback[0], fallback[1], fallback[2]) };
}

export function rampFor(colour: string | null | undefined, secondary?: string | null): Ramp {
  const rgb = parse(typeof colour === "string" ? colour : "") ?? [47, 100, 85];
  const base = hex(rgb[0], rgb[1], rgb[2]);
  const baseLuminance = luminance(rgb);
  const whiteContrast = contrast(baseLuminance, 1);
  const inkContrast = contrast(baseLuminance, luminance([34, 30, 24]));

  // The centre's own second colour, when it chose one: its own value, its own ramp. The
  // computed rotation is what a centre that never chose falls back to, so no screen is
  // ever left without a second colour.
  const chosen = parse(typeof secondary === "string" ? secondary : "");
  const second = chosen === null
    ? secondaryFor(rgb, baseLuminance)
    : { colour: chosen, hex: hex(chosen[0], chosen[1], chosen[2]) };
  const secondLuminance = relative(second.colour);

  return {
    base,
    secondary: second.hex,
    secondarySoft: mix(second.colour, -0.88),
    secondaryOn: contrast(secondLuminance, 1) >= 4.5 ? "#ffffff" : "#221e18",
    dark: mix(rgb, 0.22),
    deep: mix(rgb, 0.62),
    soft: mix(rgb, -0.9),
    tint: mix(rgb, -0.96),
    on: whiteContrast >= 4.5 || whiteContrast >= inkContrast ? "#ffffff" : "#221e18",
    ring: `${base}33`,
    glow: `${base}1f`,
    light: mix(rgb, -0.45),
    // The dark shade is a surface of its own (the rail of a centre with no second colour),
    // so it carries its own readable colour rather than borrowing the base's.
    darkOn: contrast(relative(mixToRgb(rgb, 0.22)), 1) >= 4.5 ? "#ffffff" : "#221e18",
    // The rail: the second colour as a wash - ten per cent of it over white - so a vivid
    // second colour is a hint on the surface rather than the surface itself. The readable
    // colour, the line between sections and the selected row all follow from that wash.
    // The rail is the console's own paper; the second colour is the accent on it, never the
    // surface. A pale second colour cannot be a word - #96e3e8 on paper is under 2:1 - so a
    // darker shade of it is derived for the words and marks, and the pale one is kept for
    // the fill behind a dark word.
    rail: "#f1ebe0",
    railOn: INK_HEX,
    railLine: `${INK_HEX}1f`,
    railActive: mix(second.colour, -0.78),
    railBar: secondaryInk(second.colour),
    railAccentInk: secondaryInk(second.colour),
  };
}

/**
 * The second colour as a word on the console's paper.
 *
 * A pale accent (#96e3e8 is one) is a fill, not a word: on paper it reads at under 2:1.
 * This walks it toward black until it passes 4.5:1 against the paper, so a centre's accent
 * can label a row or mark an icon without a second colour being invented for it.
 */
const secondaryInk = (colour: [number, number, number]): string => {
  const paper = relative([241, 235, 224]);

  for (const step of [0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6]) {
    const candidate = mixToRgb(colour, step);

    if (contrast(relative(candidate), paper) >= 4.5) {
      return hex(candidate[0], candidate[1], candidate[2]);
    }
  }

  return mix(colour, 0.6);
};

/** Every variable the interface reads, as one object the shell writes onto the root. */
export function brandVariables(colour: string | null | undefined, secondary?: string | null): Record<string, string> {
  const ramp = rampFor(colour, secondary);

  return {
    "--brand": ramp.base,
    "--color-secondary": ramp.secondary,
    "--secondary": ramp.secondary,
    "--secondary-soft": ramp.secondarySoft,
    "--secondary-on": ramp.secondaryOn,
    "--brand-dark": ramp.dark,
    "--brand-deep": ramp.deep,
    "--brand-soft": ramp.soft,
    "--brand-tint": ramp.tint,
    "--brand-on": ramp.on,
    "--brand-ring": ramp.ring,
    "--brand-glow": ramp.glow,
    "--brand-light": ramp.light,
    "--brand-dark-on": ramp.darkOn,
    "--rail": ramp.rail,
    "--rail-on": ramp.railOn,
    "--rail-line": ramp.railLine,
    "--rail-active": ramp.railActive,
    "--rail-bar": ramp.railBar,
    "--rail-accent-ink": ramp.railAccentInk,
  };
}
