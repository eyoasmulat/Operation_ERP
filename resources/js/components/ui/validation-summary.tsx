export default function ValidationSummary({ errors }: { errors: Record<string, string> }) {
    const messages = Object.values(errors);

    if (messages.length === 0) return null;

    return (
        <div role="alert" className="rounded-md bg-red-50 p-4 text-sm text-red-700 ring-1 ring-red-200">
            <p className="font-medium">Please fix the following:</p>
            <ul className="mt-1 list-disc pl-5">
                {messages.map((message, index) => (
                    <li key={index}>{message}</li>
                ))}
            </ul>
        </div>
    );
}