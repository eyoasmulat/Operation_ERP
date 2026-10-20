type Props = {
    errors: Record<string, string | undefined>;
};

export default function ValidationSummary({ errors }: Props) {
    const messages = Object.values(errors).filter((message): message is string => Boolean(message));

    if (messages.length === 0) {
        return null;
    }

    return (
        <div role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200">
            <p className="font-medium">Please fix the following:</p>
            <ul className="mt-1 list-inside list-disc">
                {messages.map((message) => (
                    <li key={message}>{message}</li>
                ))}
            </ul>
        </div>
    );
}
