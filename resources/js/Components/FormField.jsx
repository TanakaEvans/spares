export default function FormField({ label, htmlFor, error, required = false, help, children, className = '' }) {
    return (
        <div data-invalid={error ? '' : undefined} className={`space-y-1.5 ${className}`}>
            {label && (
                <label htmlFor={htmlFor} className="block text-sm font-medium text-slate-900">
                    {label}
                    {required && <span className="text-red-600 ml-0.5">*</span>}
                </label>
            )}
            {children}
            {help && !error && <p className="text-xs text-slate-600">{help}</p>}
            {error && <p role="alert" className="text-sm font-medium text-red-600">{error}</p>}
        </div>
    );
}
