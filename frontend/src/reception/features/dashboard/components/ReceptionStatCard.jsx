const ReceptionStatCard = ({ title, value, description }) => {
    return (
        <div className="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
            <p className="text-sm text-gray-500">
                {title}
            </p>

            <h3 className="text-3xl font-bold text-slate-800 mt-2">
                {value ?? 0}
            </h3>

            {description && (
                <p className="text-sm text-gray-500 mt-2">
                    {description}
                </p>
            )}
        </div>
    );
};

export default ReceptionStatCard;