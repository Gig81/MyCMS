/**
 * Ref callback per elementi fissi (header, footer, barre sticky): ne pubblica l'altezza in una variabile
 * CSS sulla radice del documento, usata da `scroll-padding-*` e dagli altri elementi sticky perché ancore,
 * focus e contenuti non finiscano sotto di loro. L'altezza cambia con il contenuto e con la larghezza
 * della finestra: si osserva con ResizeObserver.
 */
export function trackHeight(variable: string) {
  return (element: HTMLElement | null): (() => void) | undefined => {
    if (element === null || typeof ResizeObserver === 'undefined') {
      return undefined;
    }
    const root = document.documentElement;
    const observer = new ResizeObserver(() => {
      root.style.setProperty(variable, `${String(element.offsetHeight)}px`);
    });
    observer.observe(element);
    return () => {
      observer.disconnect();
      root.style.removeProperty(variable);
    };
  };
}
