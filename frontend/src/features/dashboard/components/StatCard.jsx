const variants = {
    forest: 'bg-forest text-white border-forest',
    sand: 'bg-sand text-forest border-sand',
    white: 'bg-surface text-forest border-line',
}

function StatCard({
    title,
    value,
    description,
    icon: Icon,
    variant = 'white',
}) {
    return (
        <article
            className={`flex min-w-0 flex-col gap-3 rounded-card border p-4 sm:p-5 ${variants[variant]}`}
        >
            <div className="flex items-start justify-between gap-3">

                <h2 className="min-w-0 wrap-anywhere text-sm font-bold">
                    {title}
                </h2>

                <Icon
                    size={23}
                    strokeWidth={1.7}
                    className="shrink-0"
                    aria-hidden="true"
                />

            </div>

            <p className="mt-auto wrap-anywhere text-3xl font-extrabold sm:text-4xl">
                {value}
            </p>

            {description && <p className="text-xs font-medium opacity-80">
                {description}
            </p>}

        </article>
    )
}

export default StatCard
