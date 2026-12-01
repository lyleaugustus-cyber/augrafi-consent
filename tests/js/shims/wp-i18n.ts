export const __ = (s: string): string => s;
export const sprintf = (fmt: string, ...args: Array<string | number>): string => {
	let i = 0;
	return fmt.replace(/%(\d+\$)?[sd]/g, (_m, pos?: string) => String(args[pos ? parseInt(pos, 10) - 1 : i++]));
};
