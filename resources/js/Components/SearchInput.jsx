import { useEffect, useRef, useState } from 'react';
import { Search, X } from 'lucide-react';

// Debounced search input. Scanner-friendly: Enter fires immediately (ui-rules §2).
export default function SearchInput({
    value: given,
    onSearch,
    placeholder = 'Search…',
    delay = 300,
    autoFocus = false,
    className = '',
    id,
}) {
    const initialValue = given ?? '';
    const [value, setValue] = useState(initialValue);
    const timer = useRef(null);
    const inputRef = useRef(null);

    // An answer to an earlier letter must not take away what was typed since.
    const asked = useRef([]);
    useEffect(() => {
        const i = asked.current.lastIndexOf(initialValue.trim());
        if (i >= 0) { asked.current.splice(0, i + 1); return; }
        clearTimeout(timer.current);
        setValue(initialValue);
    }, [initialValue]);
    useEffect(() => () => clearTimeout(timer.current), []);

    function fire(v) {
        clearTimeout(timer.current);
        if (v.trim() !== initialValue.trim()) asked.current.push(v.trim());
        onSearch?.(v);
    }

    function handleChange(e) {
        const v = e.target.value;
        setValue(v);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => fire(v), delay);
    }

    function handleKeyDown(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            fire(value);
        }
        if (e.key === 'Escape' && value) {
            setValue('');
            fire('');
        }
    }

    function clear() {
        setValue('');
        fire('');
        inputRef.current?.focus();
    }

    return (
        <div className={`relative ${className}`}>
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-slate-500 pointer-events-none" />
            <input
                ref={inputRef}
                id={id}
                type="text"
                value={value}
                onChange={handleChange}
                onKeyDown={handleKeyDown}
                placeholder={placeholder}
                autoFocus={autoFocus}
                className={`w-full rounded-lg border border-slate-300 pl-10 text-sm ${value ? 'pr-10' : 'pr-3'}`}
            />
            {value && (
                <button
                    type="button"
                    onClick={clear}
                    aria-label="Clear search"
                    className="absolute right-1.5 top-1/2 -translate-y-1/2 p-1.5 rounded text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                >
                    <X className="w-4 h-4" />
                </button>
            )}
        </div>
    );
}
