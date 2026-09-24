/** Cartesian product of the given arrays, as an array of tuples. */
export function cartesian(arrays) {
    return arrays.reduce((acc, curr) => {
        const res = [];
        acc.forEach(a => {
            curr.forEach(c => {
                res.push([...a, c]);
            });
        });
        return res;
    }, [[]]);
}
