export default function InputError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return <p className="mt-1 text-[13px] text-destructive">{message}</p>;
}
