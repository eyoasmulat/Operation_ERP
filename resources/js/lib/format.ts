
export function fullName(
    firstName: string | null | undefined,
    lastName: string | null | undefined,
): string {
    return [firstName, lastName]
        .filter((part) => part?.trim())
        .join(' ');
}
