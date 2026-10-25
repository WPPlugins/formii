/**
 * TourStep — スポットライトツアーの1ステップコンテンツ
 *
 * @param {Object} props
 * @param {string} props.title       ステップタイトル
 * @param {string} props.description ステップ説明文
 * @param {Object} [props.link]      任意のリンク { label, href }
 */
const TourStep = ( { title, description, link } ) => {
	return (
		<div className="formii-tour-step">
			<h2 className="formii-tour-step__title">{ title }</h2>
			<p className="formii-tour-step__description">{ description }</p>
			{ link && (
				<a href={ link.href } className="formii-tour-step__link">
					{ link.label }
				</a>
			) }
		</div>
	);
};

export default TourStep;
