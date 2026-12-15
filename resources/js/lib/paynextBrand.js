/**
 * Cores de marca do Paynext DS para as telas do comprador e do aluno (checkout e área de
 * membros). As cores configuradas pelo vendedor continuam salvas, mas não são aplicadas:
 * o visual é sempre o do Design System. Em hex (não var()) porque alguns componentes
 * anexam transparência ao código (ex.: `primary + '18'`).
 */
export const PN_PRIMARY = '#E1FB4D';
export const PN_INK = '#151718';
export const PN_CANVAS_DARK = '#0A0C0D';

/** Paleta de séries dos gráficos do painel (cores BrasaPay: petróleo, verde, azul, âmbar), por tema. */
export function pnChartPalette(isDark) {
    return isDark ? ['#5CC8C1', '#8CD44E', '#7CC4FF', '#FFC857'] : ['#0A7179', '#8CD44E', '#3F73B3', '#B97800'];
}
