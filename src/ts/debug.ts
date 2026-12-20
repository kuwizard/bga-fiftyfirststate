const isDebug = window.location.host === 'studio.boardgamearena.com' || window.location.hash.indexOf('debug') > -1;

export const debug: (...args: unknown[]) => void = isDebug ? console.info.bind(window.console) : () => {};
