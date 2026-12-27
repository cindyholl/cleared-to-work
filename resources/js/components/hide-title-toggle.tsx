export default function HideTitleToggle({
    checked,
    onChange,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    return (
        <label className="flex items-start gap-3 text-sm">
            <input type="hidden" name="hide_title" value="0" />
            <input
                type="checkbox"
                name="hide_title"
                value="1"
                checked={checked}
                onChange={(event) => onChange(event.target.checked)}
                className="mt-1 size-4"
            />
            <span>
                <span className="font-medium">Hide title</span>
                <span className="mt-1 block text-muted-foreground">
                    Use this when the HTML already shows a title.
                </span>
            </span>
        </label>
    );
}
