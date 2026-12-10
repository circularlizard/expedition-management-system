import React from 'react';
import type { VolunteerPathway } from '@seee/contracts';

export interface PathwaySelectorProps {
    value: VolunteerPathway;
    onChange: (pathway: VolunteerPathway) => void;
}

const PATHWAY_OPTIONS: Array<{
    value: VolunteerPathway;
    title: string;
    description: string;
}> = [
    {
        value: 'expeditions',
        title: 'Expedition Weekends',
        description:
            'Browse upcoming Training, Practice, and Qualifier weekends and mark your availability.',
    },
    {
        value: 'non_event',
        title: 'Non-Event / Support Roles Only',
        description:
            'Help behind the scenes with kit, transport, or admin without signing up for expedition weekends.',
    },
    {
        value: 'both',
        title: 'Both',
        description:
            'Combine non-event support roles and expedition weekend availability in one submission.',
    },
];

export const PathwaySelector: React.FC<PathwaySelectorProps> = ({ value, onChange }) => {
    return (
        <section className="ems-vp-section" aria-labelledby="ems-vp-pathway-heading">
            <h2 id="ems-vp-pathway-heading" className="ems-vp-section-title">
                1. How would you like to volunteer?
            </h2>
            <p className="ems-vp-section-help">
                Choose whether you want to support expedition weekends, non-event roles, or both.
            </p>
            <div className="ems-vp-pathway-grid" role="radiogroup" aria-label="Volunteer pathway">
                {PATHWAY_OPTIONS.map((option) => {
                    const selected = value === option.value;
                    return (
                        <label
                            key={option.value}
                            className={`ems-vp-pathway-card${selected ? ' is-selected' : ''}`}
                        >
                            <input
                                type="radio"
                                name="ems_volunteer_pathway"
                                value={option.value}
                                checked={selected}
                                onChange={() => onChange(option.value)}
                                className="ems-vp-pathway-radio"
                            />
                            <span className="ems-vp-pathway-title">{option.title}</span>
                            <span className="ems-vp-pathway-desc">{option.description}</span>
                        </label>
                    );
                })}
            </div>
        </section>
    );
};
