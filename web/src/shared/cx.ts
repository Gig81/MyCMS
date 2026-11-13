/** Unisce i nomi di classe (dei CSS Modules) ignorando quelli assenti o falsi. */
export function cx(...classes: (string | false | null | undefined)[]): string {
  return classes.filter((c): c is string => typeof c === 'string' && c !== '').join(' ');
}
